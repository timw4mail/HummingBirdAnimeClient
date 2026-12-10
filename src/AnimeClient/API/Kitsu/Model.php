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

namespace Aviat\AnimeClient\API\Kitsu;

use Aviat\AnimeClient\API\CacheTrait;
use Aviat\AnimeClient\API\Enum\AnimeWatchingStatus\Kitsu as KitsuWatchingStatus;
use Aviat\AnimeClient\API\Enum\MangaReadingStatus\Kitsu as KitsuReadingStatus;
use Aviat\AnimeClient\API\FailedResponseException;
use Aviat\AnimeClient\API\Kitsu\Enum\MediaStatus;
use Aviat\AnimeClient\API\Kitsu\Transformer\AnimeHistoryTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\AnimeListTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\AnimeTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\LibraryEntryTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\MangaHistoryTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\MangaListTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\MangaTransformer;
use Aviat\AnimeClient\API\Mapping\AnimeWatchingStatus;
use Aviat\AnimeClient\API\Mapping\MangaReadingStatus;
use Aviat\AnimeClient\Enum\MediaType;
use Aviat\AnimeClient\Kitsu as K;
use Aviat\AnimeClient\Types\Anime;
use Aviat\AnimeClient\Types\AnimeListItem;
use Aviat\AnimeClient\Types\MangaListItem;
use Aviat\AnimeClient\Types\MangaPage;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use Throwable;

use function Aviat\AnimeClient\getApiClient;

use const Aviat\AnimeClient\SESSION_SEGMENT;

/**
 * Kitsu API Model
 */
final class Model
{
	use CacheTrait;

	use ContainerAware;

	use RequestBuilderTrait;

	use MutationTrait;

	protected const LIST_PAGE_SIZE = 100;

	private AnimeTransformer $animeTransformer;

	private MangaTransformer $mangaTransformer;

	private null|string $cachedUserId = null;

	/**
	 * Constructor
	 */
	public function __construct(
		protected ListItem $listItem,
	) {
		$this->animeTransformer = new AnimeTransformer();
		$this->mangaTransformer = new MangaTransformer();
	}

	/**
	 * Get the access token from the Kitsu API
	 *
	 * @return array<string, mixed>|false
	 */
	public function authenticate(string $username, string $password): array|false
	{
		try
		{
			$response = $this->requestBuilder->getResponse('POST', K::AUTH_URL, [
				'headers' => [
					'accept' => null,
					'Content-type' => 'application/x-www-form-urlencoded',
					'client_id' => null,
					'client_secret' => null,
				],
				'form_params' => [
					'grant_type' => 'password',
					'username' => $username,
					'password' => $password,
				],
			]);

			$status = $response->getStatus();
			$rawBody = $response->getBody()->buffer();

			if ($status < 200 || $status >= 300)
			{
				$this->container->getLogger('kitsu-request')?->warning('Kitsu authentication failed', [
					'status' => $status,
				]);

				return false;
			}

			$data = Json::decode($rawBody);
		}
		catch (Throwable $e)
		{
			$this->container->getLogger('kitsu-request')?->error('Kitsu authentication error', [
				'exception' => $e->getMessage(),
			]);

			return false;
		}

		if (is_array($data) && array_key_exists('access_token', $data))
		{
			return $data;
		}

		return false;
	}

	/**
	 * Extend the current session with a refresh token
	 *
	 * @return array<string, mixed>|false
	 */
	public function reAuthenticate(string $token): array|false
	{
		try
		{
			$response = $this->requestBuilder->getResponse('POST', K::AUTH_URL, [
				'headers' => [
					'accept' => null,
					'Content-type' => 'application/x-www-form-urlencoded',
					'Accept-encoding' => '*',
				],
				'form_params' => [
					'grant_type' => 'refresh_token',
					'refresh_token' => $token,
				],
			]);

			$status = $response->getStatus();
			$rawBody = $response->getBody()->buffer();

			if ($status < 200 || $status >= 300)
			{
				$this->container->getLogger('kitsu-request')?->warning('Kitsu re-authentication failed', [
					'status' => $status,
				]);

				return false;
			}

			$data = Json::decode($rawBody);
		}
		catch (Throwable $e)
		{
			$this->container->getLogger('kitsu-request')?->error('Kitsu re-authentication error', [
				'exception' => $e->getMessage(),
			]);

			return false;
		}

		if (is_array($data) && array_key_exists('access_token', $data))
		{
			return $data;
		}

		return false;
	}

	/**
	 * Get the userid for a username from Kitsu
	 *
	 * @throws FailedResponseException
	 */
	public function getUserIdByUsername(null|string $username = null): string
	{
		if ($username === null)
		{
			$username = $this->getUsername();
		}

		$cacheKey = K::AUTH_USER_ID_KEY . '-' . strtolower($username);

		$userId = $this->getCached(
			$cacheKey,
			function (string $username) {
				$data = $this->requestBuilder->runQuery('GetUserId', [
					'slug' => $username,
				]);

				return $data['data']['findProfileBySlug']['id'] ?? null;
			},
			[$username],
		);

		if (! is_string($userId) || $userId === '')
		{
			throw new FailedResponseException("Unable to resolve Kitsu user ID for '{$username}'");
		}

		return $userId;
	}

	/**
	 * Get information about a character
	 *
	 * @return mixed[]
	 */
	public function getCharacter(string $slug): array
	{
		return $this->requestBuilder->runQuery('CharacterDetails', [
			'slug' => $slug,
		]);
	}

	/**
	 * Get information about a person
	 *
	 * @return mixed[]
	 */
	public function getPerson(string $slug): array
	{
		return $this->getCached(
			"kitsu-person-{$slug}",
			fn () => $this->requestBuilder->runQuery('PersonDetails', [
				'slug' => $slug,
			]),
		);
	}

	/**
	 * Get profile information for the configured user
	 *
	 * @return mixed[]
	 */
	public function getUserData(string $username): array
	{
		return $this->requestBuilder->runQuery('UserDetails', [
			'slug' => $username,
		]);
	}

	// -------------------------------------------------------------------------
	// ! Anime-specific methods
	// -------------------------------------------------------------------------
	/**
	 * Get information about a particular anime
	 */
	public function getAnime(string $slug): Anime
	{
		$baseData = $this->requestBuilder->runQuery('AnimeDetails', [
			'slug' => $slug,
		]);

		if ($baseData === [])
		{
			return Anime::from([]);
		}

		return $this->animeTransformer->transform($baseData);
	}

	public function getRandomAnime(): Anime
	{
		$baseData = $this->requestBuilder->runQuery('RandomMedia', [
			'type' => 'ANIME',
		]);

		return $this->animeTransformer->transform($baseData);
	}

	public function getRandomLibraryAnime(string $_status): Anime
	{
		// @TODO
		return Anime::from([]);
	}

	/**
	 * Get information about a particular anime
	 */
	public function getAnimeById(string $animeId): Anime
	{
		$baseData = $this->requestBuilder->runQuery('AnimeDetailsById', [
			'id' => $animeId,
		]);

		return $this->animeTransformer->transform($baseData);
	}

	/**
	 * Retrieve the data for the anime watch history page
	 *
	 * @return mixed[]
	 */
	public function getAnimeHistory(): array
	{
		$key = K::ANIME_HISTORY_LIST_CACHE_KEY;
		$list = $this->cache->get($key, null);

		if ($list === null)
		{
			$raw = $this->getHistoryList();

			$list = new AnimeHistoryTransformer()->transform($raw);

			$this->cache->set($key, $list);
		}

		return $list;
	}

	/**
	 * Get the anime list for the configured user
	 *
	 * @param string $status - The watching status to filter the list with
	 * @return mixed[]
	 */
	public function getAnimeList(string $status): array
	{
		$key = "kitsu-anime-list-{$status}";

		$list = $this->cache->get($key, null);

		if ($list === null)
		{
			$data = $this->getList(MediaType::ANIME, $status);

			// Bail out on no data
			if ($data === [])
			{
				return [];
			}

			$transformer = new AnimeListTransformer();
			$transformed = $transformer->transformCollection($data);
			$keyed = [];

			foreach ($transformed as $item)
			{
				$keyed[$item['id']] = $item;
			}

			$list = $keyed;
			$this->cache->set($key, $list);
		}

		return $list;
	}

	/**
	 * Get the number of anime list items
	 *
	 * @param string $status - Optional status to filter by
	 */
	public function getAnimeListCount(string $status = ''): int
	{
		return $this->getListCount(MediaType::ANIME, $status);
	}

	/**
	 * Get all the anime entries, that are organized for output to html
	 *
	 * @return array<string, mixed>
	 */
	public function getFullOrganizedAnimeList(): array
	{
		$output = [];

		$statuses = KitsuWatchingStatus::getConstList();

		foreach ($statuses as $status)
		{
			if (! is_string($status) || ! array_key_exists($status, AnimeWatchingStatus::KITSU_TO_TITLE))
			{
				continue;
			}

			$mappedStatus = AnimeWatchingStatus::KITSU_TO_TITLE[$status];
			$output[$mappedStatus] = $this->getAnimeList($status);
		}

		return $output;
	}

	// -------------------------------------------------------------------------
	// ! Manga-specific methods
	// -------------------------------------------------------------------------
	/**
	 * Get information about a particular manga
	 */
	public function getManga(string $slug): MangaPage
	{
		$baseData = $this->requestBuilder->runQuery('MangaDetails', [
			'slug' => $slug,
		]);

		if ($baseData === [])
		{
			return MangaPage::from([]);
		}

		return $this->mangaTransformer->transform($baseData);
	}

	public function getRandomManga(): MangaPage
	{
		$baseData = $this->requestBuilder->runQuery('RandomMedia', [
			'type' => 'MANGA',
		]);

		return $this->mangaTransformer->transform($baseData);
	}

	/**
	 * Get information about a particular manga
	 */
	public function getMangaById(string $mangaId): MangaPage
	{
		$baseData = $this->requestBuilder->runQuery('MangaDetailsById', [
			'id' => $mangaId,
		]);

		return $this->mangaTransformer->transform($baseData);
	}

	/**
	 * Retrieve the data for the manga read history page
	 *
	 * @return mixed[]
	 */
	public function getMangaHistory(): array
	{
		$key = K::MANGA_HISTORY_LIST_CACHE_KEY;
		$list = $this->cache->get($key, null);

		if ($list === null)
		{
			$raw = $this->getHistoryList();
			$list = new MangaHistoryTransformer()->transform($raw);

			$this->cache->set($key, $list);
		}

		return $list;
	}

	/**
	 * Get the manga list for the configured user
	 *
	 * @param string $status - The reading status by which to filter the list
	 * @return mixed[]
	 */
	public function getMangaList(string $status): array
	{
		$key = "kitsu-manga-list-{$status}";

		$list = $this->cache->get($key, null);

		if ($list === null)
		{
			$data = $this->getList(MediaType::MANGA, $status);

			// Bail out on no data
			if ($data === [])
			{
				return [];
			}

			$transformer = new MangaListTransformer();
			$transformed = $transformer->transformCollection($data);
			$keyed = [];

			foreach ($transformed as $item)
			{
				$keyed[$item['id']] = $item;
			}

			$list = $keyed;
			$this->cache->set($key, $list);
		}

		return $list;
	}

	/**
	 * Get the number of manga list items
	 *
	 * @param string $status - Optional status to filter by
	 */
	public function getMangaListCount(string $status = ''): int
	{
		return $this->getListCount(MediaType::MANGA, $status);
	}

	/**
	 * Get all Manga lists
	 *
	 * @return array<string, mixed[]>
	 */
	public function getFullOrganizedMangaList(): array
	{
		$statuses = KitsuReadingStatus::getConstList();
		$output = [];

		foreach ($statuses as $status)
		{
			if (! is_string($status) || ! array_key_exists($status, MangaReadingStatus::KITSU_TO_TITLE))
			{
				continue;
			}

			$mappedStatus = MangaReadingStatus::KITSU_TO_TITLE[$status];
			$output[$mappedStatus] = $this->getMangaList($status);
		}

		return $output;
	}

	// ------------------------------------------------------------------------
	// Base methods
	// ------------------------------------------------------------------------
	/**
	 * Search for an anime or manga
	 *
	 * @param string $type - 'anime' or 'manga'
	 * @param string $query - name of the item to search for
	 * @return array<int, array<string, mixed>>
	 */
	public function search(string $type, string $query): array
	{
		$uType = ucfirst(strtolower($type));
		$raw = $this->requestBuilder->runQuery("Search{$uType}", [
			'query' => $query,
		]);

		$nodes = $raw['data']["search{$uType}ByTitle"]['nodes'] ?? [];
		if (! is_array($nodes))
		{
			return [];
		}

		$data = [];

		foreach ($nodes as $item)
		{
			if (! is_array($item))
			{
				continue;
			}

			$searchItem = [
				'id' => $item['id'] ?? '',
				'slug' => $item['slug'] ?? '',
				'coverImage' => K::getPosterImage($item),
				'canonicalTitle' => $item['titles']['canonical'] ?? '',
				'titles' => K::getTitles($item['titles'] ?? []),
				'libraryEntry' => $item['myLibraryEntry'] ?? null,
			];

			// Search for External mapping
			$mappingNodes = $item['mappings']['nodes'] ?? null;
			if (is_array($mappingNodes))
			{
				foreach ($mappingNodes as $mapping)
				{
					if (! is_array($mapping))
					{
						continue;
					}

					if (($mapping['externalSite'] ?? null) === 'ANILIST_' . strtoupper($type))
					{
						$searchItem['anilist_id'] = $mapping['externalId'] ?? null;
					}

					if (($mapping['externalSite'] ?? null) === 'MYANIMELIST_' . strtoupper($type))
					{
						$searchItem['mal_id'] = $mapping['externalId'] ?? null;
					}
				}
			}

			$data[] = $searchItem;
		}

		return $data;
	}

	/**
	 * Find a media item on Kitsu by its associated MAL id
	 *
	 * @param string $type "anime" or "manga"
	 */
	public function getKitsuIdFromMALId(string $malId, string $type = 'anime'): null|string
	{
		$raw = $this->requestBuilder->runQuery('GetIdByMapping', [
			'id' => $malId,
			'site' => strtoupper("MYANIMELIST_{$type}"),
		]);

		return $raw['data']['lookupMapping']['id'] ?? null;
	}

	/**
	 * Get the data for a specific list item, generally for editing
	 *
	 * @param string $listId - The unique identifier of that list item
	 * @return AnimeListItem|MangaListItem|array<string, mixed>
	 */
	public function getListItem(string $listId): AnimeListItem|MangaListItem|array
	{
		$baseData = $this->listItem->get($listId);
		$entry = $baseData['data']['findLibraryEntryById'] ?? null;
		if (! is_array($entry) || $entry === [])
		{
			// We need to get the errors...
			return $baseData;
		}

		return new LibraryEntryTransformer()->transform($entry);
	}

	/**
	 * @return mixed[]
	 */
	public function getThumbList(string $type): array
	{
		return $this->getZippedListPerStatus('GetLibraryThumbs', $type);
	}

	/**
	 * Get the data to sync Kitsu anime/manga list with another API
	 *
	 * @return mixed[]
	 */
	public function getSyncList(string $type): array
	{
		return $this->getZippedListPerStatus('GetSyncLibrary', $type);
	}

	/**
	 * Get the aggregated pages of anime or manga history
	 *
	 * @return mixed[]
	 */
	private function getHistoryList(): array
	{
		return $this->requestBuilder->runQuery('GetUserHistory', [
			'slug' => $this->getUsername(),
		]);
	}

	/**
	 * Get all the raw data for the current list, chunking by status
	 *
	 * @param string $queryName - The GraphQL query
	 * @param string $type - Media type (anime, manga)
	 * @return list<mixed>
	 */
	private function getZippedListPerStatus(string $queryName, string $type): array
	{
		$statusPages = [];

		// Although I can fetch the whole list without segregating by status,
		// this way is much faster...
		foreach (MediaStatus::getConstList() as $status)
		{
			$statusPages[] = $this->getZippedList($queryName, $type, $status);
		}

		return array_values(array_merge(...$statusPages));
	}

	/**
	 * Get all the raw data for the current list
	 *
	 * @param string $queryName - The GraphQL query
	 * @param string $type - Media type (anime, manga)
	 * @param string $status - Media 'consumption' status
	 * @return array<mixed>
	 */
	private function getZippedList(string $queryName, string $type, string $status): array
	{
		$pages = [];

		foreach ($this->getListPages($queryName, $type, $status) as $page)
		{
			$pages[] = $page;
		}

		return array_merge(...$pages);
	}

	/**
	 * Get the raw anime/manga list from GraphQL
	 *
	 * @return mixed[]
	 */
	private function getList(MediaType $type, string $status = ''): array
	{
		return $this->getZippedList('GetLibrary', $type->value, $status);
	}

	/**
	 * A generator returning the relevant snippet for each 'page' of
	 * a media list request
	 *
	 * @param string $queryName - The GraphQL query
	 * @param string $type - Media type (anime, manga)
	 * @param string $status - Media 'consumption' status
	 * @return iterable<array<string, mixed>>
	 */
	private function getListPages(string $queryName, string $type, string $status): iterable
	{
		$cursor = '';
		$username = $this->getUsername();

		while (true)
		{
			$vars = [
				'type' => strtoupper($type),
				'slug' => $username,
			];
			if ($status !== '')
			{
				$vars['status'] = strtoupper($status);
			}

			if ($cursor !== '')
			{
				$vars['after'] = $cursor;
			}

			$request = $this->requestBuilder->queryRequest($queryName, $vars);
			$logger = $this->container->getLogger('kitsu-graphql');

			try
			{
				$response = getApiClient()->request($request);
				$statusCode = $response->getStatus();
				$json = $response->getBody()->buffer();
			}
			catch (Throwable $e)
			{
				$logger?->error('Kitsu list page transport error', [
					'query' => $queryName,
					'exception' => $e->getMessage(),
				]);

				throw new FailedResponseException(
					"Failed fetching Kitsu list page ({$queryName}): {$e->getMessage()}",
					0,
					$e,
				);
			}

			if ($statusCode < 200 || $statusCode >= 300)
			{
				$logger?->warning('Non-2xx response fetching Kitsu list page', [
					'query' => $queryName,
					'status' => $statusCode,
					'body' => mb_substr($json, 0, 500),
				]);

				throw new FailedResponseException(
					"Kitsu list page ({$queryName}) returned HTTP {$statusCode}",
					$statusCode,
				);
			}

			try
			{
				$rawData = Json::decode($json);
			}
			catch (JsonException $e)
			{
				$logger?->error('Invalid JSON fetching Kitsu list page', [
					'query' => $queryName,
					'error' => $e->getMessage(),
				]);

				throw new FailedResponseException(
					"Invalid JSON from Kitsu list page ({$queryName}): {$e->getMessage()}",
					$statusCode,
					$e,
				);
			}

			$data = $rawData['data']['findProfileBySlug']['library']['all'] ?? [];
			$page = is_array($data) ? ($data['pageInfo'] ?? []) : [];
			if (! is_array($data) || $data === [])
			{
				// Clear session and cached auth token in case the error is an invalid token.
				$segment = $this->container->get('session')
					->getSegment(SESSION_SEGMENT);
				$segment->clear();
				$this->cache->delete(K::AUTH_TOKEN_CACHE_KEY);

				$logger?->warning('Empty or invalid Kitsu list page response', [
					'query' => $queryName,
					'errors' => $rawData['errors'] ?? null,
				]);

				break;
			}

			$nodes = $data['nodes'] ?? [];
			if (is_array($nodes))
			{
				yield $nodes;
			}

			if (! is_array($page) || $page === [] || ($page['hasNextPage'] ?? false) === false)
			{
				break;
			}

			$cursor = (string) ($page['endCursor'] ?? '');
			if ($cursor === '')
			{
				break;
			}
		}
	}

	private function getListCount(MediaType $type, string $status = ''): int
	{
		$args = [
			'type' => strtoupper($type->value),
			'slug' => $this->getUsername(),
		];
		if ($status !== '')
		{
			$args['status'] = strtoupper($status);
		}

		$res = $this->requestBuilder->runQuery('GetLibraryCount', $args);

		return (int) ($res['data']['findProfileBySlug']['library']['all']['totalCount'] ?? 0);
	}

	private function getUserId(): string
	{
		if ($this->cachedUserId === null)
		{
			$this->cachedUserId = $this->getUserIdByUsername($this->getUsername());
		}

		return $this->cachedUserId;
	}

	/**
	 * Get the kitsu username from config
	 */
	private function getUsername(): string
	{
		return $this
			->getContainer()
			->get('config')
			->get(['kitsu_username']);
	}
}
