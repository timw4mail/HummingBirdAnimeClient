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

namespace Aviat\Ion\Router;

/**
 * Represents a route that successfully matched an incoming request
 */
final readonly class MatchedRoute
{
	/**
	 * @param array<string, string> $params
	 */
	public function __construct(
		public string $name,
		public string $path,
		public string $controller,
		public string $action,
		public array $params = [],
	) {}
}
