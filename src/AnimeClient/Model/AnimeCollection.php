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

namespace Aviat\AnimeClient\Model;

use Aviat\Ion\Di\ContainerInterface;
use PDO;
use PDOException;

/**
 * Model for getting anime collection data
 *
 * @mago-expect lint:no-empty-catch-clause
 */
final class AnimeCollection extends Collection
{
	/**
	 * Anime API Model
	 */
	protected Anime $animeModel;

	/**
	 * Create the collection model
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);
		$this->animeModel = $container->get('anime-model');
	}

	/**
	 * Get collection from the database, and organize by media type
	 *
	 * @return mixed[]
	 */
	public function getCollection(): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$rawCollection = $this->getCollectionFromDatabase();

		$collection = [];

		foreach ($rawCollection as $row)
		{
			if (array_key_exists($row['media'], $collection))
			{
				$collection[$row['media']][] = $row;
			}
			else
			{
				$collection[$row['media']] = [$row];
			}
		}

		return $collection;
	}

	/**
	 * Get the collection from the database
	 *
	 * @return mixed[]
	 */
	public function getFlatCollection(): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$query = $this->db
			->select('a.hummingbird_id, slug, title, alternate_title, show_type,
			 age_rating, episode_count, episode_length, cover_image, notes')
			->from('anime_set a')
			->orderBy('title')
			->get();

		// Add genres associated with each item
		$rows = $query->fetchAll(PDO::FETCH_ASSOC);
		$genres = $this->getGenreList();
		$media = $this->getMediaList();

		if ($rows === [])
		{
			return [];
		}

		foreach ($rows as &$row)
		{
			$id = $row['hummingbird_id'];

			$row['genres'] = array_key_exists($id, $genres)
				? $genres[$id]
				: [];

			$row['media'] = array_key_exists($id, $media)
				? $media[$id]
				: [];

			sort($row['genres']);
		}

		return $rows;
	}

	/**
	 * Get list of media types
	 *
	 * @return array<string, mixed>
	 */
	public function getMediaTypeList(): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$flatList = [];

		$query = $this->db
			->select('id, type')
			->from('media')
			->get();

		$rows = $query->fetchAll(PDO::FETCH_ASSOC);
		if ($rows === [])
		{
			return [];
		}

		foreach ($rows as $row)
		{
			$flatList[$row['id']] = $row['type'];
		}

		// Organize the media types into groups
		// @TODO: make this more database-driven, rather than hardcoded
		return [
			'Common' => [
				2 => $flatList[2], // Blu-ray
				3 => $flatList[3], // DVD
				7 => $flatList[7], // Digital
				4 => $flatList[4], // Bootleg
			],
			'Retro' => [
				5 => $flatList[5], // LaserDisc
				6 => $flatList[6], // VHS
				9 => $flatList[9], // Betamax
				8 => $flatList[8], // Video CD
			],
			'Other' => [
				10 => $flatList[10], // UMD
				11 => $flatList[11], // Other
			],
		];
	}

	/**
	 * Add an item to the anime collection
	 */
	public function add(mixed $data): void
	{
		if ($this->db === null)
		{
			return;
		}

		// Check that the anime doesn't already exist
		if ($this->has($data['id']))
		{
			return;
		}

		$id = $data['id'];
		$anime = $this->animeModel->getAnimeById($id);
		$altTitles = is_array($anime->titles ?? null) ? $anime->titles : [];
		$rawTitle = $anime['title'] ?? null;
		$title = is_string($rawTitle) && $rawTitle !== ''
			? $rawTitle
			: (array_shift($altTitles) ?? '');

		$this->db->set([
			'hummingbird_id' => $id,
			'slug' => $anime->slug,
			'title' => $title,
			'alternate_title' => implode('<br />', $altTitles),
			'show_type' => $anime->show_type,
			'age_rating' => $anime->age_rating,
			'cover_image' => $anime->cover_image,
			'episode_count' => $anime->episode_count,
			'episode_length' => $anime->episode_length,
			'notes' => $data['notes'] ?? '',
		])->insert('anime_set');

		$this->updateMediaLink($id, $data['media_id'] ?? []);
		$this->updateGenres($id, $anime['genres'] ?? null);
	}

	/**
	 * Verify that an item was added
	 * @param array<mixed> $data
	 */
	public function wasAdded(array $data): bool
	{
		if ($this->db === null)
		{
			return false;
		}

		$row = $this->get($data['id']);

		return $row !== [];
	}

	/**
	 * Update a collection item
	 * @param array<mixed> $data
	 */
	public function update(array $data): void
	{
		if ($this->db === null)
		{
			return;
		}

		// If there's no id to update, don't update
		if (! array_key_exists('hummingbird_id', $data))
		{
			return;
		}

		$id = $data['hummingbird_id'];
		$media = $data['media_id'];
		unset($data['hummingbird_id'], $data['media_id']);

		// If updating from the 'add' page, there
		// might be no data to actually update in
		// the anime_set table
		if ($data !== [])
		{
			$this->db
				->set($data)
				->where('hummingbird_id', $id)
				->update('anime_set');
		}

		// Update media and genres
		$this->updateMediaLink($id, $media);
		$this->updateGenres($id);
	}

	/**
	 * Verify that the collection item was updated
	 * @param array<mixed> $data
	 */
	public function wasUpdated(array $data): bool
	{
		if ($this->db === null || ! array_key_exists('hummingbird_id', $data))
		{
			return false;
		}

		$row = $this->get($data['hummingbird_id']);

		if ($row === [])
		{
			return false;
		}

		foreach ($data as $key => $value)
		{
			if (! array_key_exists($key, $row) || is_array($row[$key]))
			{
				continue;
			}

			if ((string) $row[$key] !== (string) $value)
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Remove a collection item
	 * @param array<mixed> $data
	 */
	public function delete(array $data): void
	{
		if ($this->db === null)
		{
			return;
		}

		// If there's no id to update, don't delete
		if (! array_key_exists('hummingbird_id', $data))
		{
			return;
		}

		$this->db->beginTransaction();

		try
		{
			$this->db->where('hummingbird_id', $data['hummingbird_id'])->delete('anime_set_genre_link');
			$this->db->where('hummingbird_id', $data['hummingbird_id'])->delete('anime_set_media_link');
			$this->db->where('hummingbird_id', $data['hummingbird_id'])->delete('anime_set');
			$this->db->commit();
		}
		catch (PDOException $e)
		{
			$this->db->rollBack();
			$this->container->getLogger()?->error('Failed to delete collection item', [
				'hummingbird_id' => $data['hummingbird_id'],
				'exception' => $e->getMessage(),
			]);
		}
	}

	/**
	 * @param array<mixed> $data
	 * @return bool
	 */
	public function wasDeleted(array $data): bool
	{
		if ($this->db === null)
		{
			return false;
		}

		return $this->has($data['hummingbird_id']) === false;
	}

	/**
	 * Get the details of a collection item
	 *
	 * @return mixed[]
	 */
	public function get(int|string $kitsuId): array
	{
		if ($this->db === null)
		{
			return [];
		}

		// Get the main row data
		$row = $this->db
			->from('anime_set')
			->where('hummingbird_id', $kitsuId)
			->get()
			->fetch(PDO::FETCH_ASSOC);

		if ($row === false)
		{
			return [];
		}

		// Get the media ids
		$mediaRows = $this->db
			->select('media_id')
			->from('anime_set_media_link')
			->where('hummingbird_id', $kitsuId)
			->get()
			->fetchAll(PDO::FETCH_ASSOC);

		if ($mediaRows === [])
		{
			return [];
		}

		$row['media_id'] = array_column($mediaRows, 'media_id');

		return $row;
	}

	/**
	 * Does this anime already exist in the collection?
	 */
	public function has(int|string $kitsuId): bool
	{
		if ($this->db === null)
		{
			return false;
		}

		$row = $this->db
			->select('hummingbird_id')
			->from('anime_set')
			->where('hummingbird_id', $kitsuId)
			->get()
			->fetch(PDO::FETCH_ASSOC);

		return $row !== false;
	}

	/**
	 * Get genres for anime collection items
	 *
	 * @param list<int> $filter - The list of ids to skip
	 * @return mixed[]
	 */
	public function getGenreList(array $filter = []): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$output = [];

		// Catch the missing table PDOException
		// so that the collection does not show an
		// error by default
		try {
			$this->db
				->select('hummingbird_id, genre')
				->from('anime_set_genre_link gl')
				->join('genres g', 'g.id=gl.genre_id', 'left');

			if ($filter !== [])
			{
				$this->db->whereIn('hummingbird_id', $filter);
			}

			$query = $this->db
				->orderBy('hummingbird_id')
				->orderBy('genre')
				->get();

			$rows = $query->fetchAll(PDO::FETCH_ASSOC);
			if ($rows === [])
			{
				return [];
			}

			foreach ($rows as $row)
			{
				$id = $row['hummingbird_id'];
				$genre = $row['genre'];

				// Empty genre names aren't useful
				if ($genre === null || $genre === '')
				{
					continue;
				}

				if (array_key_exists($id, $output))
				{
					$output[$id][] = $genre;
				}
				else
				{
					$output[$id] = [$genre];
				}
			}
		}
		catch (PDOException $e)
		{
			$this->container->getLogger()?->warning('Failed to query anime collection genres', [
				'exception' => $e->getMessage(),
			]);
		}

		$this->db->resetQuery();

		return $output;
	}

	/**
	 * Get media for anime collection items
	 *
	 * @param array<string, string> $filter
	 * @return mixed[]
	 */
	public function getMediaList(array $filter = []): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$output = [];

		// Catch the missing table PDOException
		// so that the collection does not show an
		// error by default
		try {
			$this->db
				->select('m.type as media, hummingbird_id')
				->from('anime_set_media_link ml')
				->join('media m', 'm.id=ml.media_id', 'left');

			if ($filter !== [])
			{
				$this->db->whereIn('hummingbird_id', $filter);
			}

			$query = $this->db
				->orderBy('hummingbird_id')
				->orderBy('media')
				->get();

			$rows = $query->fetchAll(PDO::FETCH_ASSOC);
			if ($rows === [])
			{
				return [];
			}

			foreach ($rows as $row)
			{
				$id = $row['hummingbird_id'];
				$media = $row['media'];

				// Empty media types
				if ($media === null || $media === '')
				{
					continue;
				}

				if (array_key_exists($id, $output))
				{
					$output[$id][] = $media;
				}
				else
				{
					$output[$id] = [$media];
				}
			}
		}
		catch (PDOException $e)
		{
			$this->container->getLogger()?->warning('Failed to query anime collection media list', [
				'exception' => $e->getMessage(),
			]);
		}

		$this->db->resetQuery();

		return $output;
	}

	/**
	 * @param string $animeId
	 * @param array<string, mixed> $media
	 * @return void
	 */
	private function updateMediaLink(string $animeId, array $media): void
	{
		if ($this->db === null)
		{
			return;
		}

		$this->db->beginTransaction();

		try
		{
			// Delete the old entries
			$this->db->where('hummingbird_id', $animeId)->delete('anime_set_media_link');

			// Add the new entries
			$entries = [];

			foreach ($media as $id)
			{
				$entries[] = [
					'hummingbird_id' => $animeId,
					'media_id' => $id,
				];
			}

			if ($entries !== [])
			{
				$this->db->insertBatch('anime_set_media_link', $entries);
			}

			$this->db->commit();
		}
		catch (PDOException $e)
		{
			$this->db->rollBack();
			$this->container->getLogger()?->error('Failed to update media links', [
				'anime_id' => $animeId,
				'exception' => $e->getMessage(),
			]);
		}
	}

	/**
	 * Update genre information for selected anime
	 *
	 * @param string $animeId The current anime
	 * @param null|list<string> $animeGenres Optional pre-fetched genres to avoid duplicate API calls
	 */
	private function updateGenres(string $animeId, null|array $animeGenres = null): void
	{
		if ($this->db === null)
		{
			return;
		}

		// Get api information only if not already provided
		if ($animeGenres === null)
		{
			$anime = $this->animeModel->getAnimeById($animeId);
			$animeGenres = $anime['genres'] ?? [];
		}

		$this->addNewGenres($animeGenres);

		$genreInfo = $this->getGenreData();
		$genres = $genreInfo['genres'];
		$links = $genreInfo['links'];

		$linksToInsert = [];
		$flippedGenres = array_flip($genres);

		foreach ($animeGenres as $animeGenre)
		{
			if (! array_key_exists($animeGenre, $flippedGenres))
			{
				continue;
			}

			// Update link table
			// Get id of genre to put in link table
			$genreId = $flippedGenres[$animeGenre];

			$animeLinks = $links[$animeId] ?? [];

			if (! in_array($genreId, $animeLinks, true))
			{
				$linksToInsert[] = [
					'hummingbird_id' => $animeId,
					'genre_id' => $genreId,
				];
			}
		}

		if ($linksToInsert !== [])
		{
			try
			{
				$this->db->insertBatch('anime_set_genre_link', $linksToInsert);
			}
			catch (PDOException $e)
			{
				$this->container->getLogger()?->warning('Failed to insert anime genre links', [
					'anime_id' => $animeId,
					'exception' => $e->getMessage(),
				]);
			}
		}
	}

	/**
	 * Add genres to the database
	 *
	 * @param list<string> $genres
	 */
	private function addNewGenres(array $genres): void
	{
		if ($this->db === null)
		{
			return;
		}

		$existingGenres = $this->getExistingGenres();
		$newGenres = array_diff($genres, $existingGenres);

		$insert = [];

		foreach ($newGenres as $genre)
		{
			$insert[] = [
				'genre' => $genre,
			];
		}

		if ($insert === [])
		{
			return;
		}

		try
		{
			$this->db->insertBatch('genres', $insert);
		}
		catch (PDOException $e)
		{
			$this->container->getLogger()?->warning('Failed to insert new genres', [
				'exception' => $e->getMessage(),
			]);
		}
	}

	/**
	 * Get list of existing genres
	 *
	 * @return array<string, mixed[]>
	 */
	private function getGenreData(): array
	{
		return [
			'genres' => $this->getExistingGenres(),
			'links' => $this->getExistingGenreLinkEntries(),
		];
	}

	/**
	 * @return mixed[]
	 */
	private function getExistingGenres(): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$genres = [];

		// Get existing genres
		$query = $this->db
			->select('id, genre')
			->from('genres')
			->get();

		$rows = $query->fetchAll(PDO::FETCH_ASSOC);
		if ($rows === [])
		{
			return [];
		}

		foreach ($rows as $genre)
		{
			$genres[$genre['id']] = $genre['genre'];
		}

		$this->db->resetQuery();

		return $genres;
	}

	/**
	 * @return mixed[]
	 */
	private function getExistingGenreLinkEntries(): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$links = [];

		$query = $this->db
			->select('hummingbird_id, genre_id')
			->from('anime_set_genre_link')
			->get();

		$rows = $query->fetchAll(PDO::FETCH_ASSOC);
		if ($rows === [])
		{
			return [];
		}

		foreach ($rows as $link)
		{
			if (array_key_exists($link['hummingbird_id'], $links))
			{
				$links[$link['hummingbird_id']][] = $link['genre_id'];
			}
			else
			{
				$links[$link['hummingbird_id']] = [$link['genre_id']];
			}
		}

		$this->db->resetQuery();

		return $links;
	}

	/**
	 * Get full collection from the database
	 *
	 * @return mixed[]
	 */
	private function getCollectionFromDatabase(): array
	{
		if ($this->db === null)
		{
			return [];
		}

		$query = $this->db
			->select('a.hummingbird_id, slug, title, alternate_title, show_type,
			 age_rating, episode_count, episode_length, cover_image, notes, media.type as media')
			->from('anime_set a')
			->join('anime_set_media_link ml', 'ml.hummingbird_id=a.hummingbird_id', 'inner')
			->join('media', 'media.id=ml.media_id', 'inner')
			->orderBy('media')
			->orderBy('title')
			->groupBy('a.hummingbird_id, media.type')
			->get();

		// Add genres associated with each item
		$rows = $query->fetchAll(PDO::FETCH_ASSOC);
		if ($rows === [])
		{
			return [];
		}

		$genres = $this->getGenreList();

		foreach ($rows as &$row)
		{
			$id = $row['hummingbird_id'];

			$row['genres'] = array_key_exists($id, $genres)
				? $genres[$id]
				: [];

			sort($row['genres']);
		}

		return $rows;
	}
}

// End of AnimeCollectionModel.php
