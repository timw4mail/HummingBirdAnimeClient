<?php declare(strict_types=1);
/**
 * Hummingbird Anime List Client
 *
 * An API client for Kitsu to manage anime and manga watch lists
 *
 * PHP version 8.4
 *
 * @copyright   2015 - 2026  Timothy J. Warren <tim@timshome.page>
 * @license     http://www.opensource.org/licenses/mit-license.html  MIT License
 * @version     6
 * @link        https://git.timshomepage.net/timw4mail/HummingBirdAnimeClient
 */

namespace Aviat\AnimeClient\API;

use Amp\Http\Client\Form;
use Amp\Http\Client\Request;
use Aviat\Ion\Json;
use InvalidArgumentException;
use Psr\Log\LoggerAwareTrait;
use Throwable;

use function Aviat\AnimeClient\getResponse;

use const Aviat\AnimeClient\USER_AGENT;

/**
 * Wrapper around Http\Client to make it easier to build API requests
 */
abstract class APIRequestBuilder
{
	use LoggerAwareTrait;

	/**
	 * Where to look for GraphQL request files
	 */
	protected string $filePath = '';

	/**
	 * Url prefix for making url requests
	 */
	protected string $baseUrl = '';

	/**
	 * Url path of the request
	 */
	protected string $path = '';

	/**
	 * Query string for the request
	 */
	protected string $query = '';

	/**
	 * Default request headers
	 * @var array<string, string>
	 */
	protected array $defaultHeaders = [];

	/**
	 * Valid HTTP request methods
	 * @var list<string>
	 */
	protected array $validMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

	/**
	 * The current request
	 */
	protected Request $request;

	/**
	 * Do a basic minimal GET request
	 */
	public static function simpleRequest(string $uri): Request
	{
		$request = new Request($uri);
		$request->setHeader('User-Agent', USER_AGENT);
		$request->setInactivityTimeout(10.0);
		$request->setTlsHandshakeTimeout(10.0);
		$request->setTcpConnectTimeout(10.0);
		$request->setTransferTimeout(30.0);

		return $request;
	}

	/**
	 * Redact sensitive headers before writing debug logs
	 *
	 * @param array<string, mixed> $headers
	 * @return array<string, mixed>
	 */
	public static function sanitizeHeaders(array $headers): array
	{
		$sensitive = ['authorization', 'cookie', 'set-cookie', 'x-api-key'];
		$sanitized = [];

		foreach ($headers as $name => $value)
		{
			$sanitized[$name] = in_array(strtolower($name), $sensitive, true)
				? ['[REDACTED]']
				: $value;
		}

		return $sanitized;
	}

	/**
	 * Set an authorization header
	 *
	 * @param string $type The type of authorization, eg, basic, bearer, etc.
	 * @param string $value The authorization value
	 */
	public function setAuth(string $type, string $value): self
	{
		$authString = ucfirst($type) . ' ' . $value;
		$this->setHeader('Authorization', $authString);

		return $this;
	}

	/**
	 * Set a basic authentication header
	 */
	public function setBasicAuth(string $username, string $password): self
	{
		$this->setAuth('basic', base64_encode($username . ':' . $password));

		return $this;
	}

	/**
	 * Set the request body
	 */
	public function setBody(Form|string $body): self
	{
		$this->request->setBody($body);

		return $this;
	}

	/**
	 * Set body as form fields
	 *
	 * @param array<string, mixed> $fields Mapping of field names to values
	 */
	public function setFormFields(array $fields): self
	{
		$body = new Form();

		array_walk($fields, static fn (string $content, string $name) => $body->addField(
			$name,
			$content,
		));

		return $this->setBody($body);
	}

	/**
	 * Unset a request header
	 */
	public function unsetHeader(string $name): self
	{
		$this->request->removeHeader($name);

		return $this;
	}

	/**
	 * Set a request header
	 */
	public function setHeader(string $name, null|string $value = null): self
	{
		if ($name === '')
		{
			return $this;
		}

		if ($value === null)
		{
			$this->unsetHeader($name);
		}
		else
		{
			$this->request->setHeader($name, $value);
		}

		return $this;
	}

	/**
	 * Set multiple request headers
	 *
	 * name => value
	 * @param array<string, string> $headers
	 */
	public function setHeaders(array $headers): self
	{
		array_walk($headers, fn (null|string $value, string $name) => $this->setHeader($name, $value));

		return $this;
	}

	/**
	 * Set the request body
	 */
	public function setJsonBody(mixed $body): self
	{
		$requestBody = is_string($body)
			? $body
			: Json::encode($body);

		return $this->setBody($requestBody);
	}

	/**
	 * Append a query string in array format
	 *
	 * @param array<string, string> $params
	 */
	public function setQuery(array $params): self
	{
		$this->query = http_build_query($params);

		return $this;
	}

	/**
	 * Return the promise for the current request
	 *
	 * @throws Throwable
	 */
	public function getFullRequest(): Request
	{
		$this->buildUri();

		$this->logger?->debug('API Request', [
			'request_url' => (string) $this->request->getUri(),
			'request_headers' => self::sanitizeHeaders($this->request->getHeaders()),
		]);

		return $this->request;
	}

	/**
	 * Get the data from the response of the passed request
	 *
	 * @throws FailedResponseException
	 */
	public function getResponseData(Request $request): string
	{
		try
		{
			$response = getResponse($request);
			$status = $response->getStatus();
			$body = $response->getBody()->buffer();
		}
		catch (Throwable $e)
		{
			$this->logger?->error('API request failed', [
				'url' => (string) $request->getUri(),
				'exception' => $e->getMessage(),
			]);

			throw new FailedResponseException(
				"API request failed: {$e->getMessage()}",
				0,
				$e,
			);
		}

		if ($status < 200 || $status >= 300)
		{
			$this->logger?->warning('Non-2xx API response', [
				'url' => (string) $request->getUri(),
				'status' => $status,
				'body' => mb_substr($body, 0, 500),
			]);

			throw new FailedResponseException(
				"API request failed with HTTP status {$status}",
				$status,
			);
		}

		return $body;
	}

	/**
	 * Create a new http request
	 *
	 * @throws InvalidArgumentException
	 */
	public function newRequest(string $type, string $uri): self
	{
		if (! in_array($type, $this->validMethods, true))
		{
			throw new InvalidArgumentException('Invalid HTTP method');
		}

		$realUrl = str_contains($uri, '//')
			? $uri
			: $this->baseUrl . $uri;

		$this->resetState($realUrl, $type);
		$this->path = $uri;

		// Actually create the full url!
		$this->buildUri();

		if ($this->defaultHeaders !== [])
		{
			$this->setHeaders($this->defaultHeaders);
		}

		return $this;
	}

	/**
	 * Create the full request url
	 */
	private function buildUri(): Request
	{
		$url = str_contains($this->path, '//')
			? $this->path
			: $this->baseUrl . $this->path;

		if ($this->query !== '')
		{
			$url .= '?' . $this->query;
		}

		$this->request->setUri($url);

		return $this->request;
	}

	/**
	 * Reset the class state for a new request
	 */
	private function resetState(null|string $url, string $type = 'GET'): void
	{
		$requestUrl = $url ?? $this->baseUrl;
		$method = $type !== '' ? $type : 'GET';

		$this->path = '';
		$this->query = '';
		$this->request = new Request($requestUrl, $method);
		$this->request->setInactivityTimeout(10.0);
		$this->request->setTlsHandshakeTimeout(10.0);
		$this->request->setTcpConnectTimeout(10.0);
		$this->request->setTransferTimeout(30.0);
	}
}
