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

namespace Aviat\AnimeClient\Command;

use Aviat\AnimeClient\API;
use Aviat\AnimeClient\API\Anilist;
use Aviat\AnimeClient\API\Anilist\MissingIdException;
use Aviat\AnimeClient\API\Mapping\AnimeWatchingStatus;
use Aviat\AnimeClient\API\Mapping\MangaReadingStatus;
use Aviat\AnimeClient\API\ParallelAPIRequest;
use Aviat\AnimeClient\Enum;
use Aviat\AnimeClient\Enum\MediaType;
use Aviat\AnimeClient\Enum\SyncAction;
use Aviat\AnimeClient\Types\FormItem;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use ConsoleKit\Widgets;
use DateTime;
use Throwable;

/**
 * Syncs list data between Anilist and Kitsu
 */
final class SyncLists extends BaseCommand
{
	protected const int KITSU_GREATER = 1;
	protected const int ANILIST_GREATER = -1;
	protected const int SAME = 0;

	/**
	 * Model for making requests to Anilist API
	 */
	private Anilist\Model $anilistModel;

	/**
	 * Model for making requests to Kitsu API
	 */
	private API\Kitsu\Model $kitsuModel;

	/**
	 * Sync Kitsu <=> Anilist
	 *
	 * @param array<mixed> $args
	 * @param array<mixed> $options
	 * @throws ContainerException
	 * @throws NotFoundException
	 * @throws Throwable
	 */
	#[\Override]
	public function execute(array $args, array $options = []): void
	{
		$canRun = $this->init();

		if (! $canRun)
		{
			return;
		}

		foreach ([MediaType::MANGA, MediaType::ANIME] as $type)
		{
			// Main Sync flow
			$rawData = $this->fetch($type);
			$normalized = $this->transform($type, $rawData);
			$compared = $this->compare($type, $normalized);
			$this->update($type, $compared);
		}
	}

	// ------------------------------------------------------------------------
	// Main sync flow methods
	// ------------------------------------------------------------------------

	/**
	 * Set up dependencies
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	protected function init(): bool
	{
		$this->setContainer($this->setupContainer());
		$this->setCache($this->container->get('cache'));

		$config = $this->container->get('config');
		$anilistEnabled = $config->get([Enum\API::ANILIST->value, 'enabled']);

		// We can't sync kitsu against itself!
		if (! $anilistEnabled)
		{
			$this->echoErrorBox('Anlist API is not enabled. Can not sync.');

			return false;
		}

		// Authentication is required to update Kitsu
		$isKitsuAuthenticated = $this->container->get('auth')->isAuthenticated();
		if (! $isKitsuAuthenticated)
		{
			$this->echoErrorBox('Kitsu is not authenticated. Kitsu list can not be updated.');

			return false;
		}

		$this->anilistModel = $this->container->get('anilist-model');
		$this->kitsuModel = $this->container->get('kitsu-model');

		return true;
	}

	/**
	 * Get the list data
	 *
	 * @return array<string, mixed[]>
	 */
	protected function fetch(MediaType $type): array
	{
		$this->echo("Fetching {$type->value} List Data");
		$progress = new Widgets\ProgressBar($this->getConsole(), 2, 50, false);

		$anilist = $this->fetchAnilist($type);
		$progress->incr();

		$kitsu = $this->fetchKitsu($type);
		$progress->incr();

		$this->clearLine();

		return [
			Enum\API::ANILIST->value => $anilist,
			Enum\API::KITSU->value => $kitsu,
		];
	}

	/**
	 * Normalize the list data for comparison
	 *
	 * @param array<mixed> $data
	 * @return array<string, mixed[]>
	 */
	protected function transform(MediaType $type, array $data): array
	{
		$this->echo('Normalizing List Data');
		$progress = new Widgets\ProgressBar($this->getConsole(), 2, 50, false);

		$kitsu = $this->transformKitsu($type, $data[Enum\API::KITSU->value]);
		$progress->incr();

		$anilist = $this->transformAnilist($type, $data[Enum\API::ANILIST->value]);
		$progress->incr();

		$this->clearLine();

		return [
			Enum\API::ANILIST->value => $anilist,
			Enum\API::KITSU->value => $kitsu,
		];
	}

	/**
	 * Compare the lists data
	 *
	 * @param array<mixed> $data
	 * @return array<string, mixed[]>
	 */
	protected function compare(MediaType $type, array $data): array
	{
		$this->echo('Comparing List Items');

		return $this->compareLists($type, $data[Enum\API::ANILIST->value], $data[Enum\API::KITSU->value]);
	}

	/**
	 * Updated outdated list items
	 *
	 * @param array<string, mixed> $data
	 * @throws Throwable
	 */
	protected function update(MediaType $type, array $data): void
	{
		if ($data['addToAnilist'] !== [])
		{
			$count = is_countable($data['addToAnilist']) ? count($data['addToAnilist']) : 0;
			$this->echoBox("Adding {$count} missing {$type->value} list items to Anilist");
			$this->updateAnilistListItems($data['addToAnilist'], SyncAction::CREATE, $type);
		}

		if ($data['updateAnilist'] !== [])
		{
			$count = is_countable($data['updateAnilist']) ? count($data['updateAnilist']) : 0;
			$this->echoBox("Updating {$count} outdated Anilist {$type->value} list items");
			$this->updateAnilistListItems($data['updateAnilist'], SyncAction::UPDATE, $type);
		}

		if ($data['addToKitsu'] !== [])
		{
			$count = is_countable($data['addToKitsu']) ? count($data['addToKitsu']) : 0;
			$this->echoBox("Adding {$count} missing {$type->value} list items to Kitsu");
			$this->updateKitsuListItems($data['addToKitsu'], SyncAction::CREATE, $type);
		}

		if ($data['updateKitsu'] !== [])
		{
			$count = is_countable($data['updateKitsu']) ? count($data['updateKitsu']) : 0;
			$this->echoBox("Updating {$count} outdated Kitsu {$type->value} list items");
			$this->updateKitsuListItems($data['updateKitsu'], SyncAction::UPDATE, $type);
		}
	}

	// ------------------------------------------------------------------------
	// Fetch helpers
	// ------------------------------------------------------------------------

	/**
	 * @return mixed[]
	 */
	private function fetchAnilist(MediaType $type): array
	{
		static $list = [
			MediaType::ANIME->value => null,
			MediaType::MANGA->value => null,
		];

		$type = $type->value;

		// This uses a static so I don't have to fetch this list twice for a count
		if ($list[$type] === null)
		{
			try
			{
				$list[$type] = $this->anilistModel->getSyncList(strtoupper($type));
			}
			catch (Throwable $e)
			{
				$this->echoErrorBox("Anilist API exception: {$e->getMessage()}. Cannot sync.");

				exit(1);
			}
		}

		return $list[$type];
	}

	/**
	 * @return mixed[]
	 */
	private function fetchKitsu(MediaType $type): array
	{
		return $this->kitsuModel->getSyncList($type->value);
	}

	// ------------------------------------------------------------------------
	// Transform Helpers
	// ------------------------------------------------------------------------
	/**
	 * @param array<mixed> $data
	 * @return mixed[]
	 */
	private function transformKitsu(MediaType $type, array $data): array
	{
		if ($data === [])
		{
			return [];
		}

		$output = [];

		foreach ($data as $listItem)
		{
			// If there's no mapping, we can't sync, so continue
			if (! is_array($listItem['media']['mappings']['nodes']))
			{
				continue;
			}

			$malId = null;

			foreach ($listItem['media']['mappings']['nodes'] as $mapping)
			{
				$uType = strtoupper($type->value);
				if ($mapping['externalSite'] === "MYANIMELIST_{$uType}")
				{
					$malId = $mapping['externalId'];
					break;
				}
			}

			// Skip to the next item if there isn't a Anilist ID
			if ($malId === null)
			{
				continue;
			}

			$output[$listItem['media']['id']] = [
				'id' => $listItem['media']['id'],
				'slug' => $listItem['media']['slug'],
				'malId' => $malId,
				'data' => [
					'notes' => $listItem['notes'],
					'private' => $listItem['private'],
					'progress' => $listItem['progress'],
					// Comparision is done on 1-10 scale,
					// Kitsu returns 1-20 scale.
					'rating' => (int) $listItem['rating'] / 2,
					'reconsumeCount' => $listItem['reconsumeCount'],
					'reconsuming' => $listItem['reconsuming'],
					'status' => strtolower($listItem['status']),
					'updatedAt' => $listItem['progressedAt'],
				],
			];
		}

		return $output;
	}

	/**
	 * @param array<mixed> $data
	 * @return array<int|string, mixed>
	 */
	private function transformAnilist(MediaType $type, array $data): array
	{
		$transformer = match ($type)
		{
			MediaType::ANIME => new Anilist\Transformer\AnimeListTransformer(),
			MediaType::MANGA => new Anilist\Transformer\MangaListTransformer(),
			default => throw new \InvalidArgumentException("Unsupported media type: {$type->value}"),
		};

		$firstTransformed = [];

		$lists = $data['data']['MediaListCollection']['lists'] ?? [];
		if (! is_array($lists) || $lists === [])
		{
			return [];
		}

		foreach ($lists as $list)
		{
			$firstTransformed[] = $transformer->untransformCollection($list['entries'] ?? []);
		}

		$transformed = array_merge_recursive(...$firstTransformed);

		// Key the array by mal_id
		$output = [];

		foreach ($transformed as $item)
		{
			$output[$item['mal_id']] = $item->toArray();
		}

		return $output;
	}

	// ------------------------------------------------------------------------
	// Compare Helpers
	// ------------------------------------------------------------------------
	/**
	 * @param array<mixed> $anilistList
	 * @param array<mixed> $kitsuList
	 * @return array<string, mixed[]>
	 */
	private function compareLists(MediaType $type, array $anilistList, array $kitsuList): array
	{
		$itemsToAddToAnilist = [];
		$itemsToAddToKitsu = [];
		$anilistUpdateItems = [];
		$kitsuUpdateItems = [];

		$malIds = array_keys($anilistList);
		$kitsuMalIds = array_map(intval(...), array_column($kitsuList, 'malId'));
		$missingMalIds = array_filter($malIds, static fn ($id) => ! in_array($id, $kitsuMalIds, true));

		// Add items on Anilist, but not Kitsu to Kitsu
		foreach ($missingMalIds as $mid)
		{
			if (! array_key_exists($mid, $anilistList))
			{
				continue;
			}

			$data = $anilistList[$mid]['data'];
			$data['id'] = $this->kitsuModel->getKitsuIdFromMALId((string) $mid, $type->value);
			$data['type'] = $type;

			$itemsToAddToKitsu[] = $data;
		}

		foreach ($kitsuList as $kitsuItem)
		{
			$malId = $kitsuItem['malId'];

			if (array_key_exists($malId, $anilistList))
			{
				$anilistItem = $anilistList[$malId];

				$item = $this->compareListItems($kitsuItem, $anilistItem);

				if ($item === null)
				{
					continue;
				}

				if (in_array(Enum\API::KITSU->value, $item['updateType'], true))
				{
					$kitsuUpdateItems[] = $item['data'];
				}

				if (in_array(Enum\API::ANILIST->value, $item['updateType'], true))
				{
					$anilistUpdateItems[] = $item['data'];
				}

				continue;
			}

			$statusMap = $type === MediaType::ANIME ? AnimeWatchingStatus::class : MangaReadingStatus::class;

			// Looks like this item only exists on Kitsu
			$kItem = $kitsuItem['data'];
			$newItemStatus = $kItem['reconsuming'] === true
				? 'REPEATING'
				: $statusMap::KITSU_TO_ANILIST[$kItem['status']];
			$itemsToAddToAnilist[] = [
				'mal_id' => $malId,
				'data' => [
					'notes' => $kItem['notes'],
					'private' => $kItem['private'],
					'progress' => $kItem['progress'],
					'repeat' => $kItem['reconsumeCount'],
					'score' => $kItem['rating'] * 10, // 100 point score on Anilist
					'status' => $newItemStatus,
				],
			];
		}

		return [
			'addToAnilist' => $itemsToAddToAnilist,
			'updateAnilist' => $anilistUpdateItems,
			'addToKitsu' => $itemsToAddToKitsu,
			'updateKitsu' => $kitsuUpdateItems,
		];
	}

	/**
	 * Compare two list items, and return the out of date one, if one exists
	 *
	 * @param array<mixed> $kitsuItem
	 * @param array<mixed> $anilistItem
	 * @return array<mixed>|null
	 */
	private function compareListItems(array $kitsuItem, array $anilistItem): null|array
	{
		$compareKeys = [
			'notes',
			'progress',
			'rating',
			'reconsumeCount',
			'reconsuming',
			'status',
		];
		$diff = [];
		$dateDiff = $kitsuItem['data']['updatedAt'] !== null
			? new DateTime($kitsuItem['data']['updatedAt']) <=> new DateTime(
				(string) $anilistItem['data']['updatedAt'],
			)
			: 0;

		foreach ($compareKeys as $key)
		{
			$diff[$key] = $kitsuItem['data'][$key] <=> $anilistItem['data'][$key];
		}

		// No difference? Bail out early
		$diffValues = array_values($diff);
		$diffValues = array_unique($diffValues);
		if (count($diffValues) === 1 && $diffValues[0] === 0)
		{
			return null;
		}

		$update = [
			'id' => $kitsuItem['id'],
			'mal_id' => $kitsuItem['malId'],
			'data' => [],
		];
		$return = [
			'updateType' => [],
		];

		$sameNotes = $diff['notes'] === 0;
		$sameStatus = $diff['status'] === 0;
		$sameProgress = $diff['progress'] === 0;
		$sameRating = $diff['rating'] === 0;
		$sameRewatchCount = $diff['reconsumeCount'] === 0;

		// If an item is completed, make sure the 'reconsuming' flag is false
		if ($kitsuItem['data']['status'] === 'completed' && $kitsuItem['data']['reconsuming'] === true)
		{
			$update['data']['reconsuming'] = false;
			$return['updateType'][] = Enum\API::KITSU;
		}

		// If status is the same, and progress count is different, use greater progress
		if ($sameStatus && ! $sameProgress)
		{
			if ($diff['progress'] === self::KITSU_GREATER)
			{
				$update['data']['progress'] = $kitsuItem['data']['progress'];
				$return['updateType'][] = Enum\API::ANILIST;
			}
			elseif ($diff['progress'] === self::ANILIST_GREATER)
			{
				$update['data']['progress'] = $anilistItem['data']['progress'];
				$return['updateType'][] = Enum\API::KITSU;
			}
		}

		// If status is different, use the status of the more recently updated item
		if (! $sameStatus)
		{
			if ($dateDiff === self::KITSU_GREATER)
			{
				$update['data']['status'] = $kitsuItem['data']['status'];
				$return['updateType'][] = Enum\API::ANILIST;
			}
			elseif ($dateDiff === self::ANILIST_GREATER)
			{
				$update['data']['status'] = $anilistItem['data']['status'];
				$return['updateType'][] = Enum\API::KITSU;
			}
		}

		// If status and progress are different, it's a bit more complicated...
		// But, at least for now, assume newer record is correct
		if (! ($sameStatus || $sameProgress))
		{
			if ($dateDiff === self::KITSU_GREATER)
			{
				$update['data']['status'] = $kitsuItem['data']['status'];

				if ((int) $kitsuItem['data']['progress'] !== 0)
				{
					$update['data']['progress'] = $kitsuItem['data']['progress'];
				}

				$return['updateType'][] = Enum\API::ANILIST;
			}
			elseif ($dateDiff === self::ANILIST_GREATER)
			{
				$update['data']['status'] = $anilistItem['data']['status'];

				if ((int) $anilistItem['data']['progress'] !== 0)
				{
					$update['data']['progress'] = $anilistItem['data']['progress'];
				}

				$return['updateType'][] = Enum\API::KITSU;
			}
		}

		// Use the first set rating, otherwise use the newer rating
		if (! $sameRating)
		{
			if (
				$dateDiff === self::KITSU_GREATER
				&& ($kitsuItem['data']['rating'] ?? 0) !== 0
			)
			{
				$update['data']['ratingTwenty'] = $kitsuItem['data']['rating'];
				$return['updateType'][] = Enum\API::ANILIST;
			}
			elseif ($dateDiff === self::ANILIST_GREATER && $anilistItem['data']['rating'] !== 0)
			{
				$update['data']['ratingTwenty'] = $anilistItem['data']['rating'] * 2;
				$return['updateType'][] = Enum\API::KITSU;
			}
		}

		// If notes are set, use kitsu, otherwise, set kitsu from anilist
		if (! $sameNotes)
		{
			if (is_string($kitsuItem['data']['notes']) && $kitsuItem['data']['notes'] !== '')
			{
				$update['data']['notes'] = $kitsuItem['data']['notes'];
				$return['updateType'][] = Enum\API::ANILIST;
			}
			else
			{
				$update['data']['notes'] = $anilistItem['data']['notes'];
				$return['updateType'][] = Enum\API::KITSU;
			}
		}

		// Assume the larger reconsumeCount is correct
		if (! $sameRewatchCount)
		{
			if ($diff['reconsumeCount'] === self::KITSU_GREATER)
			{
				$update['data']['reconsumeCount'] = $kitsuItem['data']['reconsumeCount'];
				$return['updateType'][] = Enum\API::ANILIST;
			}
			elseif ($diff['reconsumeCount'] === self::ANILIST_GREATER)
			{
				$update['data']['reconsumeCount'] = $anilistItem['data']['reconsumeCount'];
				$return['updateType'][] = Enum\API::KITSU;
			}
		}

		// No changes? Let's bail!
		if ($return['updateType'] === [])
		{
			return $return;
		}

		$return['meta'] = [
			Enum\API::KITSU->value => $kitsuItem['data'],
			Enum\API::ANILIST->value => $anilistItem['data'],
			'dateDiff' => $dateDiff,
			'diff' => $diff,
		];
		$return['data'] = $update;
		$return['updateType'] = array_unique(array_map(
			static fn ($type) => $type->value,
			$return['updateType'],
		));

		// Fill in missing data values for update
		// so I don't have to create a really complex graphql query
		// to handle each combination of fields
		if ($return['updateType'][0] === Enum\API::ANILIST->value)
		{
			// Anilist GraphQL expects a rating from 1-100
			$prevData = [
				'notes' => $kitsuItem['data']['notes'],
				'private' => $kitsuItem['data']['private'],
				'progress' => $kitsuItem['data']['progress'],
				// Transformed Kitsu data returns a rating from 1-10
				// Anilist expects a rating from 1-100
				'rating' => $kitsuItem['data']['rating'] * 10,
				'reconsumeCount' => $kitsuItem['data']['reconsumeCount'],
				'reconsuming' => $kitsuItem['data']['reconsuming'],
				'status' => $kitsuItem['data']['status'],
			];

			$return['data']['data'] = array_merge($prevData, $return['data']['data']);
		}
		elseif ($return['updateType'][0] === Enum\API::KITSU->value)
		{
			$prevData = [
				'notes' => $anilistItem['data']['notes'],
				'private' => $anilistItem['data']['private'],
				'progress' => $anilistItem['data']['progress'] ?? 0,
				// Anilist returns a rating between 1-100
				// Kitsu expects a rating from 1-20
				'rating' => (int) $anilistItem['data']['rating'] > 0
					? (int) $anilistItem['data']['rating'] / 5
					: 0,
				'reconsumeCount' => $anilistItem['data']['reconsumeCount'],
				'reconsuming' => $anilistItem['data']['reconsuming'],
				'status' => $anilistItem['data']['status'],
			];

			$return['data']['data'] = array_merge($prevData, $return['data']['data']);
		}

		return $return;
	}

	// ------------------------------------------------------------------------
	// Update Helpers
	// ------------------------------------------------------------------------
	/**
	 * Create/Update list items on Kitsu
	 *
	 * @param array<string, mixed> $itemsToUpdate
	 * @throws Throwable
	 */
	private function updateKitsuListItems(
		array $itemsToUpdate,
		SyncAction $action = SyncAction::UPDATE,
		MediaType $type = MediaType::ANIME,
	): void {
		$requester = new ParallelAPIRequest();

		foreach ($itemsToUpdate as $key => $item)
		{
			if ($action === SyncAction::UPDATE)
			{
				$requester->addRequest(
					$this->kitsuModel->updateListItem(FormItem::from($item)),
					$key,
				);
			}
			elseif ($action === SyncAction::CREATE)
			{
				$maybeRequest = $this->kitsuModel->createListItem($item);
				if ($maybeRequest === null)
				{
					$this->echoWarning("Skipped creating Kitsu {$type->value} due to missing id ¯\\_(ツ)_/¯");

					continue;
				}

				$requester->addRequest($maybeRequest, $key);
			}
		}

		$responses = $requester->makeSettledRequests();

		foreach ($responses as $key => $result)
		{
			$id = $itemsToUpdate[$key]['id'] ?? 'unknown';
			$mal_id = $itemsToUpdate[$key]['mal_id'] ?? null;

			if ($result['error'] !== null || $result['status'] < 200 || $result['status'] >= 300)
			{
				$verb = $action === SyncAction::UPDATE ? SyncAction::UPDATE : SyncAction::CREATE;
				$this->echoError(
					"Failed to {$verb->value} Kitsu {$type->value} list item with id: {$id}, and mal_id: {$mal_id}",
				);

				continue;
			}

			try
			{
				$responseData = Json::decode($result['body']);
			}
			catch (JsonException)
			{
				$verb = $action === SyncAction::UPDATE ? SyncAction::UPDATE : SyncAction::CREATE;
				$this->echoError(
					"Invalid JSON response trying to {$verb->value} Kitsu {$type->value} list item with id: {$id}",
				);

				continue;
			}

			if (! is_array($responseData) || ! array_key_exists('errors', $responseData))
			{
				$verb = $action === SyncAction::UPDATE ? 'updated' : 'created';
				$this->echoSuccess("Successfully {$verb} Kitsu {$type->value} list item with id: {$id}");

				continue;
			}

			// Show a different message when you have an episode count mismatch
			$errorTitle = $responseData['errors'][0]['title'] ?? null;
			if ($errorTitle === 'cannot exceed length of media')
			{
				$this->echoWarning(
					"Skipped Kitsu {$type->value} {$id} due to episode count mismatch with other API",
				);

				continue;
			}

			$verb = $action === SyncAction::UPDATE ? SyncAction::UPDATE : SyncAction::CREATE;
			$this->echoError(
				"Failed to {$verb->value} Kitsu {$type->value} list item with id: {$id}, and mal_id: {$mal_id}",
			);
		}
	}

	/**
	 * Create/Update list items on Anilist
	 *
	 * @param array<string, mixed> $itemsToUpdate
	 * @throws Throwable
	 */
	private function updateAnilistListItems(
		array $itemsToUpdate,
		SyncAction $action = SyncAction::UPDATE,
		MediaType $type = MediaType::ANIME,
	): void {
		$requester = new ParallelAPIRequest();

		foreach ($itemsToUpdate as $key => $item)
		{
			if ($action === SyncAction::UPDATE)
			{
				$maybeRequest = $this->anilistModel->updateListItem(FormItem::from($item), $type->value);
				if ($maybeRequest !== null)
				{
					$requester->addRequest($maybeRequest, $key);
				}

				continue;
			}

			if ($action === SyncAction::CREATE)
			{
				try
				{
					$requester->addRequest($this->anilistModel->createFullListItem($item, $type->value), $key);
				}
				catch (MissingIdException)
				{
					// Case where there's a MAL mapping from Kitsu, but no equivalent Anilist item
					$id = $item['mal_id'] ?? 'unknown';
					$this->echoWarning(
						"Skipping Anilist {$type->value} with MAL id: {$id} due to missing mapping",
					);
				}
			}
		}

		$responses = $requester->makeSettledRequests();

		foreach ($responses as $key => $result)
		{
			$id = $itemsToUpdate[$key]['mal_id'] ?? 'unknown';

			if ($result['error'] !== null || $result['status'] < 200 || $result['status'] >= 300)
			{
				$verb = $action === SyncAction::UPDATE ? SyncAction::UPDATE : SyncAction::CREATE;
				$this->echoError("Failed to {$verb->value} Anilist {$type->value} list item with id: {$id}");

				continue;
			}

			try
			{
				$responseData = Json::decode($result['body']);
			}
			catch (JsonException)
			{
				$verb = $action === SyncAction::UPDATE ? SyncAction::UPDATE : SyncAction::CREATE;
				$this->echoError("Invalid JSON trying to {$verb->value} Anilist {$type->value} list item with id: {$id}");

				continue;
			}

			if (! is_array($responseData) || ! array_key_exists('errors', $responseData))
			{
				$verb = $action === SyncAction::UPDATE ? 'updated' : 'created';
				$this->echoSuccess("Successfully {$verb} Anilist {$type->value} list item with id: {$id}");
			}
			else
			{
				$verb = $action === SyncAction::UPDATE ? SyncAction::UPDATE : SyncAction::CREATE;
				$this->echoError("Failed to {$verb->value} Anilist {$type->value} list item with id: {$id}");
			}
		}
	}
}
