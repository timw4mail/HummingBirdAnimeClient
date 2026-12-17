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

namespace Aviat\AnimeClient\Types\Config;

use Aviat\AnimeClient\Types\AbstractType;

class RateLimit extends AbstractType
{
	public bool $enabled = true;

	/**
	 * @var array{limit: int, window: int}
	 */
	public array $global = [
		'limit' => 120,
		'window' => 60,
	];

	/**
	 * @var array<string, array{limit: int, window: int}>
	 */
	public array $routes = [];

	/**
	 * @var list<string>
	 */
	public array $trusted_proxies = [];

	/**
	 * @var list<string>
	 */
	public array $blocked_ips = [];

	public string $db_path = '';
}
