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

namespace Aviat\AnimeClient\Model;

use Amp\Http\Client\Request;
use Aviat\AnimeClient\API\Anilist;
use Aviat\AnimeClient\API\Kitsu;
use Aviat\AnimeClient\API\ParallelAPIRequest;
use Aviat\AnimeClient\Types\AnimeListItem;
use Aviat\AnimeClient\Types\FormItem;
use Aviat\AnimeClient\Types\MangaListItem;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use Throwable;

/**
 * Common functionality for Anime/Manga Models
 */
trait MediaTrait
{
	/**
	 * Is the Anilist API enabled?
	 */
	protected bool $anilistEnabled;

	/**
	 * Model for making requests to Anilist API
	 */
	protected Anilist\Model $anilistModel;

	/**
	 * Model for making requests to Kitsu API
	 */
	protected Kitsu\Model $kitsuModel;

	/**
	 * Optional DI container for logging
	 */
	protected null|ContainerInterface $mediaContainer = null;

	/**
	 * Anime constructor.
	 */
	public function __construct(ContainerInterface $container)
	{
		$this->mediaContainer = $container;
		$this->anilistModel = $container->get('anilist-model');
		$this->kitsuModel = $container->get('kitsu-model');

		$config = $container->get('config');
		$this->anilistEnabled = (bool) $config->get(['anilist', 'enabled']);
	}

	/**
	 * Search for anime by name
	 *
	 * @return mixed[]
	 */
	public function search(string $name, bool $inCollection = false): array
	{
		$data = $this->kitsuModel->search($this->type, urldecode($name));

		if ($inCollection)
		{
			// @TODO: allow filtering collection search by existing items
		}

		return $data;
	}

	/**
	 * Get information about a specific list item
	 * for editing/updating that item
	 *
	 * @return AnimeListItem|MangaListItem|array<string, mixed>
	 */
	public function getItem(string $itemId): AnimeListItem|MangaListItem|array
	{
		return $this->kitsuModel->getListItem($itemId);
	}

	/**
	 * Add an anime to your list
	 *
	 * @param array<string, mixed> $data
	 * @throws Throwable
	 */
	public function createItem(array $data): bool
	{
		$kitsuRequest = $this->kitsuModel->createListItem($data);
		if ($kitsuRequest === null)
		{
			return false;
		}

		$anilistRequest = $this->anilistEnabled
			? $this->anilistModel->createListItem($data, strtoupper($this->type))
			: null;

		$result = $this->executeDualMutation($kitsuRequest, $anilistRequest, 'create');

		return $result['ok'];
	}

	/**
	 * Increment progress for the specified anime
	 *
	 * @throws Throwable
	 * @return array<string, mixed>
	 */
	public function incrementItem(FormItem $data): array
	{
		$kitsuRequest = $this->kitsuModel->incrementListItem($data);
		$anilistRequest = $this->anilistEnabled
			? $this->anilistModel->incrementListItem($data, strtoupper($this->type))
			: null;

		$result = $this->executeDualMutation($kitsuRequest, $anilistRequest, 'increment');

		return [
			'body' => $result['body'],
			'statusCode' => $result['statusCode'],
			'anilistWarning' => $result['anilistWarning'],
		];
	}

	/**
	 * Update a list entry
	 *
	 * @throws Throwable
	 * @return array<string, mixed>
	 */
	public function updateItem(FormItem $data): array
	{
		$kitsuRequest = $this->kitsuModel->updateListItem($data);
		$anilistRequest = $this->anilistEnabled
			? $this->anilistModel->updateListItem($data, strtoupper($this->type))
			: null;

		$result = $this->executeDualMutation($kitsuRequest, $anilistRequest, 'update');

		return [
			'body' => $result['body'],
			'statusCode' => $result['statusCode'],
			'anilistWarning' => $result['anilistWarning'],
		];
	}

	/**
	 * Delete a list entry
	 *
	 * @throws Throwable
	 */
	public function deleteItem(FormItem $data): bool
	{
		$kitsuRequest = $this->kitsuModel->deleteItem($data);
		$anilistRequest = $this->anilistEnabled
			? $this->anilistModel->deleteItem($data, strtoupper($this->type))
			: null;

		$result = $this->executeDualMutation($kitsuRequest, $anilistRequest, 'delete');

		return $result['ok'];
	}

	/**
	 * Execute Kitsu and optional AniList mutations in parallel with partial-success semantics:
	 * Kitsu must succeed; AniList failure is logged and surfaced as a non-blocking warning.
	 *
	 * @return array{ok: bool, statusCode: int, body: array<string, mixed>, anilistWarning: null|string}
	 */
	private function executeDualMutation(
		Request $kitsuRequest,
		null|Request $anilistRequest,
		string $operation,
	): array {
		$requester = new ParallelAPIRequest();
		$requester->addRequest($kitsuRequest, 'kitsu');

		if ($anilistRequest !== null)
		{
			$requester->addRequest($anilistRequest, 'anilist');
		}

		$results = $requester->makeSettledRequests();
		$logger = $this->mediaContainer?->getLogger();

		$kitsuResult = $results['kitsu'] ?? ['status' => 0, 'body' => '', 'error' => 'Missing Kitsu response'];
		$kitsuParsed = $this->parseMutationResult($kitsuResult);

		$anilistWarning = null;
		if (array_key_exists('anilist', $results))
		{
			$anilistParsed = $this->parseMutationResult($results['anilist']);
			if (! $anilistParsed['ok'])
			{
				$anilistWarning = "AniList {$operation} failed: {$anilistParsed['error']}";
				$logger?->warning($anilistWarning, [
					'operation' => $operation,
					'type' => $this->type,
					'status' => $anilistParsed['statusCode'],
				]);
			}
		}

		if (! $kitsuParsed['ok'])
		{
			$logger?->error("Kitsu {$operation} failed: {$kitsuParsed['error']}", [
				'operation' => $operation,
				'type' => $this->type,
				'status' => $kitsuParsed['statusCode'],
			]);
		}

		return [
			'ok' => $kitsuParsed['ok'],
			'statusCode' => $kitsuParsed['statusCode'],
			'body' => $kitsuParsed['body'],
			'anilistWarning' => $anilistWarning,
		];
	}

	/**
	 * Parse a single settled mutation response
	 *
	 * @param array{status: int, body: string, error: null|string} $result
	 * @return array{ok: bool, statusCode: int, body: array<string, mixed>, error: null|string}
	 */
	private function parseMutationResult(array $result): array
	{
		if ($result['error'] !== null)
		{
			return [
				'ok' => false,
				'statusCode' => 500,
				'body' => [],
				'error' => $result['error'],
			];
		}

		$status = $result['status'];
		if ($status < 200 || $status >= 300)
		{
			return [
				'ok' => false,
				'statusCode' => $status,
				'body' => [],
				'error' => "HTTP {$status}",
			];
		}

		try
		{
			$decoded = Json::decode($result['body']);
		}
		catch (JsonException $e)
		{
			return [
				'ok' => false,
				'statusCode' => 502,
				'body' => [],
				'error' => "Invalid JSON: {$e->getMessage()}",
			];
		}

		if (! is_array($decoded))
		{
			return [
				'ok' => false,
				'statusCode' => 502,
				'body' => [],
				'error' => 'Unexpected non-object JSON response',
			];
		}

		if (isset($decoded['errors']) && is_array($decoded['errors']) && $decoded['errors'] !== [])
		{
			$firstMsg = $decoded['errors'][0]['message'] ?? $decoded['errors'][0]['title'] ?? 'GraphQL error';

			return [
				'ok' => false,
				'statusCode' => 400,
				'body' => $decoded,
				'error' => (string) $firstMsg,
			];
		}

		return [
			'ok' => true,
			'statusCode' => 200,
			'body' => $decoded,
			'error' => null,
		];
	}
}
