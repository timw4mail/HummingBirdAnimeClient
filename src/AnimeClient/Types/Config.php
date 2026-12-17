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

namespace Aviat\AnimeClient\Types;

class Config extends AbstractType
{
	// ------------------------------------------------------------------------
	// Config files/namespaces
	// ------------------------------------------------------------------------

	public null|Config\Anilist $anilist;

	public null|Config\Cache $cache;

	public null|Config\Database $database;

	public null|Config\RateLimit $rate_limit;

	// ------------------------------------------------------------------------
	// Settings in config.toml
	// ------------------------------------------------------------------------

	public string $root; // Path to app root

	public null|string $asset_path; // Path to public folder for urls

	/**
	 * The PHP timezone
	 */
	public string $timezone = '';

	/**
	 * Default Anime list status page, values are listed in
	 * Aviat\AnimeClient\API\Enum\AnimeWatchingStatus\Title
	 */
	public null|string $default_anime_list_path;

	/**
	 * The list to redirect to from the root url
	 * 'anime' or 'manga'
	 */
	public null|string $default_list;

	/**
	 * Default Manga list status page, values are listed in
	 * Aviat\AnimeClient\API\Enum\MangaReadingStatus\Title
	 */
	public null|string $default_manga_list_path;

	/**
	 * Default list view type
	 * 'cover_view' or 'list_view'
	 */
	public null|string $default_view_type;

	public null|string $kitsu_username;

	public bool $secure_urls = true;

	public string|bool $show_anime_collection = false;

	public string|bool $show_manga_collection = false;

	/**
	 * CSS theme: light, dark, or auto-switching
	 * 'auto', 'light', or 'dark'
	 */
	public null|string $theme = 'auto';

	public null|string $whose_list;

	/**
	 * @var array<string, string>
	 */
	public array $menus = [];

	// ------------------------------------------------------------------------
	// Generated config values
	// ------------------------------------------------------------------------

	public null|string $asset_dir; // Path to public folder for local files

	public null|string $base_config_dir;

	public null|string $config_dir;

	public null|string $data_cache_path;

	public null|string $img_cache_path;

	public null|string $view_path;

	public function setAnilist(mixed $data): void
	{
		$this->anilist = Config\Anilist::from($data);
	}

	public function setCache(mixed $data): void
	{
		$this->cache = Config\Cache::from($data);
	}

	public function setDatabase(mixed $data): void
	{
		$this->database = Config\Database::from($data);
	}

	public function setRate_limit(mixed $data): void
	{
		$this->rate_limit = Config\RateLimit::from($data);
	}
}
