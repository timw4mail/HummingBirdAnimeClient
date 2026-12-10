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
use Aviat\AnimeClient\API\AbstractListItem;
use Aviat\AnimeClient\Types\FormItemData;
use Aviat\Ion\Di\ContainerAware;
use Throwable;

/**
 * CRUD operations for Kitsu list items
 */
final class ListItem extends AbstractListItem
{
	use ContainerAware;

	use RequestBuilderTrait;

	/**
	 * @throws Throwable
	 * @param array<string, mixed> $data
	 */
	#[\Override]
	public function create(array $data): Request
	{
		return $this->requestBuilder->mutateRequest('CreateLibraryItem', [
			'id' => $data['id'],
			'status' => strtoupper($data['status']),
			'type' => strtoupper($data['type']),
			'userId' => $data['user_id'],
		]);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return Request
	 * @throws Throwable
	 */
	#[\Override]
	public function createFull(array $data): Request
	{
		$variables = [
			'id' => $data['id'],
			'mediaType' => strtoupper((string) $data['type']),
			'status' => strtoupper((string) $data['status']),
			'progress' => (int) ($data['progress'] ?? 0),
		];

		if (array_key_exists('notes', $data))
		{
			$variables['notes'] = $data['notes'];
		}

		if (array_key_exists('private', $data))
		{
			$variables['private'] = (bool) $data['private'];
		}

		if (array_key_exists('reconsumeCount', $data))
		{
			$variables['reconsumeCount'] = (int) $data['reconsumeCount'];
		}

		if (array_key_exists('reconsuming', $data))
		{
			$variables['reconsuming'] = (bool) $data['reconsuming'];
		}

		if (array_key_exists('rating', $data) && $data['rating'] !== null)
		{
			$variables['rating'] = (int) $data['rating'];
		}

		return $this->requestBuilder->mutateRequest('CreateFullLibraryItem', $variables);
	}

	/**
	 * @throws Throwable
	 */
	#[\Override]
	public function delete(string $id): Request
	{
		return $this->requestBuilder->mutateRequest('DeleteLibraryItem', [
			'id' => $id,
		]);
	}

	/**
	 * @throws Throwable
	 * @return mixed[]
	 */
	#[\Override]
	public function get(string $id): array
	{
		return $this->requestBuilder->runQuery('GetLibraryItem', [
			'id' => $id,
		]);
	}

	/**
	 * Increase the progress on the medium by 1
	 */
	#[\Override]
	public function increment(string $id, FormItemData $data): Request
	{
		return $this->requestBuilder->mutateRequest('IncrementLibraryItem', [
			'id' => $id,
			'progress' => $data->progress,
		]);
	}

	/**
	 * @throws Throwable
	 */
	#[\Override]
	public function update(string $id, FormItemData $data): Request
	{
		// Data to always send
		$updateData = [
			'id' => $id,
			'notes' => $data['notes'],
			'private' => (bool) $data['private'],
			'reconsumeCount' => (int) $data['reconsumeCount'],
			'reconsuming' => (bool) $data['reconsuming'],
			'status' => strtoupper($data['status']),
		];

		// Only send these variables if they have a value
		if ($data['progress'] !== null)
		{
			$updateData['progress'] = (int) $data['progress'];
		}

		if ($data['ratingTwenty'] !== null)
		{
			$updateData['ratingTwenty'] = (int) $data['ratingTwenty'];
		}

		return $this->requestBuilder->mutateRequest('UpdateLibraryItem', $updateData);
	}

	private function getAuthHeader(): null|string
	{
		$auth = $this->getContainer()->get('auth');
		$token = $auth->getAuthToken();

		if ($token !== null && $token !== '')
		{
			return "bearer {$token}";
		}

		return null;
	}
}
