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
use Aviat\AnimeClient\API\AbstractListItem;
use Aviat\AnimeClient\API\Enum\AnimeWatchingStatus\Anilist as AnilistStatus;
use Aviat\AnimeClient\API\Mapping\AnimeWatchingStatus;
use Aviat\AnimeClient\API\Mapping\MangaReadingStatus;
use Aviat\AnimeClient\Types\FormItemData;

/**
 * CRUD operations for MAL list items
 */
final class ListItem extends AbstractListItem
{
	use RequestBuilderTrait;

	/**
	 * Create a minimal list item
	 * @param array<string, mixed> $data
	 */
	#[\Override]
	public function create(array $data): Request
	{
		$checkedData = Types\MediaListEntry::check($data);

		return $this->requestBuilder->mutateRequest('CreateMediaListEntry', $checkedData ?? []);
	}

	/**
	 * Create a fleshed-out list item
	 * @param array<string, mixed> $data
	 */
	#[\Override]
	public function createFull(array $data): Request
	{
		$checkedData = Types\MediaListEntry::check($data);

		return $this->requestBuilder->mutateRequest('CreateFullMediaListEntry', $checkedData ?? []);
	}

	/**
	 * Delete a list item
	 */
	#[\Override]
	public function delete(string $id, string $type = 'anime'): Request
	{
		return $this->requestBuilder->mutateRequest('DeleteMediaListEntry', ['id' => $id]);
	}

	/**
	 * Get the data for a list item
	 * @return array<string, mixed>
	 */
	#[\Override]
	public function get(string $id): array
	{
		return $this->requestBuilder->runQuery('MediaListItem', ['id' => $id]);
	}

	/**
	 * Increase the progress on the medium by 1
	 */
	#[\Override]
	public function increment(string $id, FormItemData $data): Request
	{
		$checkedData = Types\MediaListEntry::check([
			'id' => $id,
			'progress' => $data->progress,
		]);

		return $this->requestBuilder->mutateRequest('IncrementMediaListEntry', $checkedData ?? []);
	}

	/**
	 * Update a list item
	 */
	#[\Override]
	public function update(string $id, FormItemData $data, string $type = 'ANIME'): Request
	{
		$notes = $data->notes ?? '';
		$progress = (int) $data->progress;
		$private = (bool) $data->private;
		$rating = $data->ratingTwenty;
		$statusMap = strtoupper($type) === 'MANGA'
			? MangaReadingStatus::KITSU_TO_ANILIST
			: AnimeWatchingStatus::KITSU_TO_ANILIST;
		$status = $data->reconsuming === true
			? AnilistStatus::REPEATING
			: ($statusMap[$data->status] ?? AnilistStatus::CURRENT);

		$payload = [
			'id' => (int) $id,
			'status' => $status,
			'progress' => $progress,
			'repeat' => (int) ($data->reconsumeCount ?? 0),
			'private' => $private,
			'notes' => $notes,
		];

		if ($rating !== null)
		{
			$payload['score'] = $rating * 5;
		}

		$updateData = Types\MediaListEntry::check($payload);

		return $this->requestBuilder->mutateRequest('UpdateMediaListEntry', $updateData ?? []);
	}
}
