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

namespace Aviat\AnimeClient\API\Kitsu;

use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Aviat\AnimeClient\API\APIRequestBuilder;
use Aviat\AnimeClient\API\FailedResponseException;
use Aviat\AnimeClient\Kitsu as K;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use LogicException;
use Throwable;

use function Aviat\AnimeClient\getResponse;

use const Aviat\AnimeClient\SESSION_SEGMENT;
use const Aviat\AnimeClient\USER_AGENT;

final class RequestBuilder extends APIRequestBuilder
{
	use ContainerAware;

	/**
	 * The base url for api requests
	 */
	protected string $baseUrl = K::GRAPHQL_ENDPOINT;

	/**
	 * Where to look for GraphQL request files
	 */
	protected string $filePath = __DIR__;

	/**
	 * HTTP headers to send with every request
	 * @var array<string, string>
	 */
	protected array $defaultHeaders = [
		'User-Agent' => USER_AGENT,
		'Accept' => 'application/vnd.api+json',
		'Content-Type' => 'application/vnd.api+json',
		'CLIENT_ID' => 'dd031b32d2f56c990b1425efe6c42ad847e7fe3ab46bf1299f05ecd856bdb7dd',
		// @mago-expect lint:no-literal-password
		'CLIENT_SECRET' => '54d7307928f63414defd96399fc31ba847961ceaecef3a5fd93144e960c0e151',
	];

	public function __construct(ContainerInterface $container)
	{
		$this->setContainer($container);
	}

	/**
	 * Create a request object
	 *
	 * @param array<string, mixed> $options
	 */
	public function setUpRequest(string $type, string $url, array $options = []): Request
	{
		$request = $this->newRequest($type, $url);

		$sessionSegment = $this
			->getContainer()
			->get('session')
			->getSegment(SESSION_SEGMENT);

		$cache = $this->getContainer()->get('cache');
		$token = null;

		if ($url !== K::AUTH_URL)
		{
			$sessionToken = $sessionSegment->get('auth_token');
			if (is_string($sessionToken) && $sessionToken !== '')
			{
				$token = $sessionToken;
				$cache->set(K::AUTH_TOKEN_CACHE_KEY, $token);
			}
			elseif (PHP_SAPI === 'cli' && $cache->has(K::AUTH_TOKEN_CACHE_KEY))
			{
				$cachedToken = $cache->get(K::AUTH_TOKEN_CACHE_KEY);
				if (is_string($cachedToken) && $cachedToken !== '')
				{
					$token = $cachedToken;
				}
			}
		}

		if ($token !== null)
		{
			$request = $request->setAuth('bearer', $token);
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
	 *
	 * @param array<string, mixed> $variables
	 * @return mixed[]
	 * @throws FailedResponseException
	 */
	public function runQuery(string $name, array $variables = []): array
	{
		$request = $this->queryRequest($name, $variables);

		return $this->executeGraphQL($request, "query:{$name}");
	}

	/**
	 * Run a GraphQL mutation
	 *
	 * @param array<string, mixed> $variables
	 * @return mixed[]
	 * @throws FailedResponseException
	 */
	public function mutate(string $name, array $variables = []): array
	{
		$request = $this->mutateRequest($name, $variables);

		return $this->executeGraphQL($request, "mutation:{$name}");
	}

	/**
	 * Execute a GraphQL request and validate HTTP status, JSON, and GraphQL errors
	 *
	 * @return array<string, mixed>
	 * @throws FailedResponseException
	 */
	private function executeGraphQL(Request $request, string $operation): array
	{
		$logger = $this->container->getLogger('kitsu-graphql');

		try
		{
			$response = getResponse($request);
			$status = $response->getStatus();
			$rawBody = $response->getBody()->buffer();
		}
		catch (Throwable $e)
		{
			$logger?->error('Kitsu GraphQL transport error', [
				'operation' => $operation,
				'exception' => $e->getMessage(),
			]);

			throw new FailedResponseException(
				"Kitsu GraphQL {$operation} failed: {$e->getMessage()}",
				0,
				$e,
			);
		}

		if ($status < 200 || $status >= 300)
		{
			$logger?->warning('Non-2xx response for Kitsu GraphQL call', [
				'operation' => $operation,
				'status' => $status,
				'body' => mb_substr($rawBody, 0, 500),
			]);

			throw new FailedResponseException(
				"Kitsu GraphQL {$operation} returned HTTP {$status}",
				$status,
			);
		}

		try
		{
			$decoded = Json::decode($rawBody);
		}
		catch (JsonException $e)
		{
			$logger?->error('Invalid JSON in Kitsu GraphQL response', [
				'operation' => $operation,
				'status' => $status,
				'error' => $e->getMessage(),
				'body' => mb_substr($rawBody, 0, 500),
			]);

			throw new FailedResponseException(
				"Invalid JSON from Kitsu GraphQL {$operation}: {$e->getMessage()}",
				$status,
				$e,
			);
		}

		if (! is_array($decoded))
		{
			throw new FailedResponseException(
				"Unexpected non-object JSON from Kitsu GraphQL {$operation}",
				$status,
			);
		}

		if (isset($decoded['errors']) && is_array($decoded['errors']) && $decoded['errors'] !== [])
		{
			$logger?->warning('Kitsu GraphQL returned errors', [
				'operation' => $operation,
				'errors' => $decoded['errors'],
			]);

			$firstMsg = $decoded['errors'][0]['message'] ?? $decoded['errors'][0]['title'] ?? 'GraphQL error';

			throw new FailedResponseException("Kitsu GraphQL {$operation} error: {$firstMsg}", $status);
		}

		return $decoded;
	}

	/**
	 * Make a request
	 * @param array<string, mixed> $options
	 */
	public function getResponse(string $type, string $url, array $options = []): Response
	{
		$logger = $this->container->getLogger('kitsu-request');
		$request = $this->setUpRequest($type, $url, $options);
		$response = getResponse($request);

		$logger?->debug('Kitsu API Response', [
			'status' => $response->getStatus(),
			'reason' => $response->getReason(),
			'headers' => self::sanitizeHeaders($response->getHeaders()),
			'requestHeaders' => self::sanitizeHeaders($request->getHeaders()),
		]);

		return $response;
	}

	/**
	 * Create a GraphQL query and return the Request object
	 * @param array<string, mixed> $variables
	 */
	public function queryRequest(string $name, array $variables = []): Request
	{
		$file = realpath("{$this->filePath}/Queries/{$name}.graphql");
		if ($file === false || ! file_exists($file))
		{
			throw new LogicException('GraphQL query file does not exist.');
		}

		return $this->graphqlRequest($file, $variables);
	}

	/**
	 * Create a GraphQL mutation request, and return the Request object
	 * @param array<string, mixed> $variables
	 */
	public function mutateRequest(string $name, array $variables = []): Request
	{
		$file = realpath("{$this->filePath}/Mutations/{$name}.graphql");
		if ($file === false || ! file_exists($file))
		{
			throw new LogicException('GraphQL mutation file does not exist.');
		}

		return $this->graphqlRequest($file, $variables);
	}

	/**
	 * @param string $file
	 * @param array<string, mixed> $variables
	 * @return Request
	 */
	private function graphqlRequest(string $file, array $variables = []): Request
	{
		$query = file_get_contents($file);
		if ($query === false)
		{
			throw new LogicException("Unable to read GraphQL file: {$file}");
		}

		$body = [
			'query' => $query,
		];

		if ($variables !== [])
		{
			$body['variables'] = $variables;
		}

		return $this->setUpRequest('POST', $this->baseUrl, [
			'body' => $body,
		]);
	}
}
