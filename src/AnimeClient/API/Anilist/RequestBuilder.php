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
 * @version     5.3
 * @link        https://git.timshomepage.net/timw4mail/HummingBirdAnimeClient
 */

namespace Aviat\AnimeClient\API\Anilist;

use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Aviat\AnimeClient\Anilist;
use Aviat\AnimeClient\API\APIRequestBuilder;
use Aviat\AnimeClient\API\FailedResponseException;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use LogicException;
use Throwable;

use function Aviat\AnimeClient\getResponse;

use const Aviat\AnimeClient\USER_AGENT;

final class RequestBuilder extends APIRequestBuilder
{
	use ContainerAware;

	/**
	 * The base url for api requests
	 */
	protected string $baseUrl = Anilist::BASE_URL;

	/**
	 * Valid HTTP request methods
	 * @var list<string>
	 */
	protected array $validMethods = ['POST'];

	/**
	 * HTTP headers to send with every request
	 * @var array<string, string>
	 */
	protected array $defaultHeaders = [
		'Accept' => 'application/json',
		// 'Accept-Encoding' => 'gzip',
		'Content-type' => 'application/json',
		'User-Agent' => USER_AGENT,
	];

	public function __construct(ContainerInterface $container)
	{
		$this->setContainer($container);
	}

	/**
	 * Create a request object
	 * @param array<string, mixed> $options
	 * @throws Throwable
	 */
	public function setUpRequest(string $url, array $options = []): Request
	{
		$config = $this->getContainer()->get('config');
		$anilistConfig = $config->get('anilist');

		$request = $this->newRequest('POST', $url);

		// You can only authenticate the request if you
		// actually have an access_token saved
		if ($config->has(['anilist', 'access_token']))
		{
			$request = $request->setAuth('bearer', $anilistConfig['access_token']);
		}

		if (array_key_exists('form_params', $options))
		{
			$request = $request->setFormFields($options['form_params']);
		}

		if (array_key_exists('query', $options))
		{
			$request = $request->setQuery($options['query']);
		}

		if (array_key_exists('body', $options))
		{
			$request = $request->setJsonBody($options['body']);
		}

		if (array_key_exists('headers', $options))
		{
			$request = $request->setHeaders($options['headers']);
		}

		return $request->getFullRequest();
	}

	/**
	 * Run a GraphQL API query
	 * @param array<string, mixed> $variables
	 * @return array<string, mixed>
	 */
	public function runQuery(string $name, array $variables = []): array
	{
		$file = __DIR__ . "/Queries/{$name}.graphql";
		if (! file_exists($file))
		{
			throw new LogicException('GraphQL query file does not exist.');
		}

		$query = file_get_contents($file);
		if ($query === false)
		{
			throw new LogicException("Unable to read GraphQL query file: {$file}");
		}

		$body = [
			'query' => $query,
		];

		if ($variables !== [])
		{
			$body['variables'] = $variables;
		}

		return $this->postRequest([
			'body' => $body,
		], "query:{$name}");
	}

	/**
	 * @param array<string, mixed> $variables
	 * @throws Throwable
	 */
	public function mutateRequest(string $name, array $variables = []): Request
	{
		$file = __DIR__ . "/Mutations/{$name}.graphql";
		if (! file_exists($file))
		{
			throw new LogicException('GraphQL mutation file does not exist.');
		}

		$query = file_get_contents($file);
		if ($query === false)
		{
			throw new LogicException("Unable to read GraphQL mutation file: {$file}");
		}

		$body = [
			'query' => $query,
		];

		if ($variables !== [])
		{
			$body['variables'] = $variables;
		}

		return $this->setUpRequest(Anilist::BASE_URL, [
			'body' => $body,
		]);
	}

	/**
	 * @param array<string, mixed> $variables
	 * @throws FailedResponseException
	 * @return array<string, mixed>
	 */
	public function mutate(string $name, array $variables = []): array
	{
		$request = $this->mutateRequest($name, $variables);

		return $this->executeRequest($request, "mutation:{$name}");
	}

	/**
	 * Make a request
	 * @param array<string, mixed> $options
	 * @throws Throwable
	 */
	private function getResponse(string $url, array $options = []): Response
	{
		$request = $this->setUpRequest($url, $options);

		return $this->getResponseFromRequest($request);
	}

	/**
	 * @throws Throwable
	 */
	public function getResponseFromRequest(Request $request): Response
	{
		$logger = $this->container->getLogger('anilist-request');

		$response = getResponse($request);

		$logger?->debug('Anilist response', [
			'status' => $response->getStatus(),
			'reason' => $response->getReason(),
			'headers' => self::sanitizeHeaders($response->getHeaders()),
			'requestHeaders' => self::sanitizeHeaders($request->getHeaders()),
		]);

		return $response;
	}

	/**
	 * Remove some boilerplate for post requests
	 * @param array<string, mixed> $options
	 * @return array<string, mixed>
	 * @throws FailedResponseException
	 */
	protected function postRequest(array $options = [], string $operation = 'post'): array
	{
		$request = $this->setUpRequest(Anilist::BASE_URL, $options);

		return $this->executeRequest($request, $operation);
	}

	/**
	 * Execute an AniList GraphQL request and validate status, JSON, and GraphQL errors
	 *
	 * @return array<string, mixed>
	 * @throws FailedResponseException
	 */
	private function executeRequest(Request $request, string $operation): array
	{
		$logger = $this->container->getLogger('anilist-request');

		try
		{
			$response = $this->getResponseFromRequest($request);
			$status = $response->getStatus();
			$rawBody = $response->getBody()->buffer();
		}
		catch (Throwable $e)
		{
			$logger?->error('Anilist GraphQL transport error', [
				'operation' => $operation,
				'exception' => $e->getMessage(),
			]);

			throw new FailedResponseException(
				"Anilist {$operation} failed: {$e->getMessage()}",
				0,
				$e,
			);
		}

		if ($status < 200 || $status >= 300)
		{
			$logger?->warning('Non-2xx response for Anilist POST api call', [
				'operation' => $operation,
				'status' => $status,
				'body' => mb_substr($rawBody, 0, 500),
			]);

			throw new FailedResponseException(
				"Anilist {$operation} returned HTTP {$status}",
				$status,
			);
		}

		try
		{
			$decoded = Json::decode($rawBody);
		}
		catch (JsonException $e)
		{
			$logger?->error('Invalid JSON in Anilist response', [
				'operation' => $operation,
				'status' => $status,
				'error' => $e->getMessage(),
				'body' => mb_substr($rawBody, 0, 500),
			]);

			throw new FailedResponseException(
				"Invalid JSON from Anilist {$operation}: {$e->getMessage()}",
				$status,
				$e,
			);
		}

		if (! is_array($decoded))
		{
			throw new FailedResponseException(
				"Unexpected non-object JSON from Anilist {$operation}",
				$status,
			);
		}

		if (isset($decoded['errors']) && is_array($decoded['errors']) && $decoded['errors'] !== [])
		{
			$logger?->warning('Anilist GraphQL returned errors', [
				'operation' => $operation,
				'errors' => $decoded['errors'],
			]);

			$firstMsg = $decoded['errors'][0]['message'] ?? 'GraphQL error';

			throw new FailedResponseException("Anilist {$operation} error: {$firstMsg}", $status);
		}

		return $decoded;
	}
}
