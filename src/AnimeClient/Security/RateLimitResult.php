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

namespace Aviat\AnimeClient\Security;

/**
 * Value object representing the outcome of a rate-limit check.
 */
final readonly class RateLimitResult
{
	public function __construct(
		public bool $allowed,
		public int $limit,
		public int $remaining,
		public int $retryAfter,
		public int $resetAt,
		public string $bucket,
		public bool $blocked = false,
	) {}
}
