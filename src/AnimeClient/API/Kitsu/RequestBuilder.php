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
use Aviat\AnimeClient\API\AbstractGraphQLRequestBuilder;
use Aviat\AnimeClient\API\FailedResponseException;
use Aviat\AnimeClient\Kitsu as K;

use function Aviat\AnimeClient\getResponse;

use const Aviat\AnimeClient\SESSION_SEGMENT;
use const Aviat\AnimeClient\USER_AGENT;

/**
 * Wrapper around Http\Client to make it easier to build Kitsu API requests
 */
class RequestBuilder extends AbstractGraphQLRequestBuilder
{
	protected string $apiName = 'Kitsu';

	protected string $graphqlLogChannel = 'kitsu-graphql';

	/**
	 * Where to look for GraphQL request files
	 */
	protected string $filePath = __DIR__;

	/**
	 * The base url for api requests
	 */
	protected string $baseUrl = K::GRAPHQL_ENDPOINT;

	/**
	 * Valid HTTP request methods
	 * @var list<string>
	 */
	protected array $validMethods = ['GET', 'POST', 'PATCH', 'DELETE'];

	/**
	 * HTTP headers to send with every request
	 * @var array<string, string>
	 */
	protected array $defaultHeaders = [
		'Accept' => 'application/json',
		'Content-type' => 'application/json',
		'User-Agent' => USER_AGENT,
	];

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

		return $this->applyRequestOptions($request, $options)->getFullRequest();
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
		return $this->executeGraphQL($this->queryRequest($name, $variables), "query:{$name}");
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
		return $this->executeGraphQL($this->mutateRequest($name, $variables), "mutation:{$name}");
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
		return $this->setUpRequest('POST', $this->baseUrl, [
			'body' => $this->loadGraphQLPayload('Queries', $name, $variables),
		]);
	}

	/**
	 * Create a GraphQL mutation request, and return the Request object
	 * @param array<string, mixed> $variables
	 */
	public function mutateRequest(string $name, array $variables = []): Request
	{
		return $this->setUpRequest('POST', $this->baseUrl, [
			'body' => $this->loadGraphQLPayload('Mutations', $name, $variables),
		]);
	}
}
