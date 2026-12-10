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
use Aviat\AnimeClient\API\AbstractGraphQLRequestBuilder;
use Aviat\AnimeClient\API\FailedResponseException;
use Throwable;

use function Aviat\AnimeClient\getResponse;

use const Aviat\AnimeClient\USER_AGENT;

final class RequestBuilder extends AbstractGraphQLRequestBuilder
{
	protected string $apiName = 'Anilist';

	protected string $graphqlLogChannel = 'anilist-request';

	protected string $filePath = __DIR__;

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
		'Content-type' => 'application/json',
		'User-Agent' => USER_AGENT,
	];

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

		return $this->applyRequestOptions($request, $options)->getFullRequest();
	}

	/**
	 * Run a GraphQL API query
	 * @param array<string, mixed> $variables
	 * @return array<string, mixed>
	 * @throws FailedResponseException
	 */
	public function runQuery(string $name, array $variables = []): array
	{
		$request = $this->setUpRequest(Anilist::BASE_URL, [
			'body' => $this->loadGraphQLPayload('Queries', $name, $variables),
		]);

		return $this->executeGraphQL($request, "query:{$name}");
	}

	/**
	 * @param array<string, mixed> $variables
	 * @throws Throwable
	 */
	public function mutateRequest(string $name, array $variables = []): Request
	{
		return $this->setUpRequest(Anilist::BASE_URL, [
			'body' => $this->loadGraphQLPayload('Mutations', $name, $variables),
		]);
	}

	/**
	 * @param array<string, mixed> $variables
	 * @throws FailedResponseException
	 * @return array<string, mixed>
	 */
	public function mutate(string $name, array $variables = []): array
	{
		return $this->executeGraphQL($this->mutateRequest($name, $variables), "mutation:{$name}");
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
}
