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

namespace Aviat\AnimeClient\API;

use Amp\Future;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Throwable;

use function Amp\async;
use function Aviat\AnimeClient\getApiClient;

/**
 * Class to simplify making and validating simultaneous requests
 */
final class ParallelAPIRequest
{
	/**
	 * Set of requests to make in parallel
	 *
	 * @var array<string|int, string|Request>
	 */
	private array $requests = [];

	/**
	 * Add a request
	 */
	public function addRequest(string|Request $request, string|int|null $key = null): self
	{
		if ($key !== null)
		{
			$this->requests[$key] = $request;

			return $this;
		}

		$this->requests[] = $request;

		return $this;
	}

	/**
	 * Add multiple requests
	 *
	 * @param Request[]|string[] $requests
	 */
	public function addRequests(array $requests): self
	{
		array_walk($requests, $this->addRequest(...));

		return $this;
	}

	/**
	 * Make the requests, and return the body for each
	 *
	 * @return array<string|int, mixed>
	 * @throws Throwable
	 */
	public function makeRequests(): array
	{
		$futures = [];

		foreach ($this->requests as $key => $url)
		{
			$futures[$key] = async(static fn () => self::bodyHandler($url));
		}

		return Future\await($futures);
	}

	/**
	 * Make the requests and return the response objects
	 *
	 * @return array<string|int, mixed>
	 * @throws Throwable
	 */
	public function getResponses(): array
	{
		$futures = [];

		foreach ($this->requests as $key => $url)
		{
			$futures[$key] = async(static fn () => self::responseHandler($url));
		}

		return Future\await($futures);
	}

	/**
	 * Make the requests and settle each independently so a single failure
	 * does not discard other completed responses.
	 *
	 * @return array<string|int, array{status: int, body: string, error: null|string}>
	 */
	public function makeSettledRequests(): array
	{
		$futures = [];

		foreach ($this->requests as $key => $url)
		{
			$futures[$key] = async(static function () use ($url): array {
				try
				{
					$response = self::responseHandler($url);

					return [
						'status' => $response->getStatus(),
						'body' => $response->getBody()->buffer(),
						'error' => null,
					];
				}
				catch (Throwable $e)
				{
					return [
						'status' => 0,
						'body' => '',
						'error' => $e->getMessage(),
					];
				}
			});
		}

		return Future\await($futures);
	}

	private static function bodyHandler(string|Request $uri): string
	{
		$response = self::responseHandler($uri);

		return $response->getBody()->buffer();
	}

	private static function responseHandler(string|Request $uri): Response
	{
		$client = getApiClient();

		if (is_string($uri))
		{
			$uri = APIRequestBuilder::simpleRequest($uri);
		}

		return $client->request($uri);
	}
}
