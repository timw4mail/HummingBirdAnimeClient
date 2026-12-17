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

use Psr\SimpleCache\CacheInterface;

/**
 * Fixed-window IP rate limiter backed by PSR-16 cache with SQLite fallback.
 */
final class RateLimiter
{
	/**
	 * @param array{
	 *     enabled?: bool,
	 *     global?: array{limit: int, window: int},
	 *     routes?: array<string, array{limit: int, window: int}>,
	 *     trusted_proxies?: list<string>,
	 *     blocked_ips?: list<string>,
	 *     db_path?: string
	 * } $config
	 */
	public function __construct(
		private readonly CacheInterface $cache,
		private readonly IpTracker $tracker,
		private readonly array $config = [],
		private readonly bool $useCache = true,
	) {}

	/**
	 * Evaluate rate limits for the given IP and optional route name.
	 */
	public function check(string $ip, null|string $routeName = null, null|int $now = null): RateLimitResult
	{
		$now ??= time();

		$blockedIps = $this->config['blocked_ips'] ?? [];
		if ($blockedIps !== [] && IpMatcher::matchesAny($ip, $blockedIps))
		{
			return new RateLimitResult(
				allowed: false,
				limit: 0,
				remaining: 0,
				retryAfter: 0,
				resetAt: $now,
				bucket: 'blocked',
				blocked: true,
			);
		}

		$routeLimits = $this->config['routes'] ?? [];
		$routeResult = null;

		if ($routeName !== null && array_key_exists($routeName, $routeLimits))
		{
			$rule = $routeLimits[$routeName];
			$routeResult = $this->checkBucket(
				"route:{$routeName}",
				$ip,
				(int) $rule['limit'],
				(int) $rule['window'],
				$now,
			);

			if (! $routeResult->allowed)
			{
				return $routeResult;
			}
		}

		$globalRule = $this->config['global'] ?? ['limit' => 120, 'window' => 60];
		$globalResult = $this->checkBucket(
			'global',
			$ip,
			(int) $globalRule['limit'],
			(int) $globalRule['window'],
			$now,
		);

		if (! $globalResult->allowed || $routeResult === null)
		{
			return $globalResult;
		}

		return $routeResult->remaining < $globalResult->remaining ? $routeResult : $globalResult;
	}

	private function checkBucket(
		string $bucket,
		string $ip,
		int $limit,
		int $windowSeconds,
		int $now,
	): RateLimitResult {
		$key = 'rate_limit_' . sha1("{$bucket}:{$ip}");
		$counter = $this->increment($key, $windowSeconds, $now);

		$hits = $counter['hits'];
		$resetAt = $counter['resetAt'];
		$allowed = $hits <= $limit;
		$remaining = max(0, $limit - $hits);
		$retryAfter = $allowed ? 0 : max(1, $resetAt - $now);

		return new RateLimitResult(
			allowed: $allowed,
			limit: $limit,
			remaining: $remaining,
			retryAfter: $retryAfter,
			resetAt: $resetAt,
			bucket: $bucket,
		);
	}

	/**
	 * @return array{hits: int, resetAt: int}
	 */
	private function increment(string $key, int $windowSeconds, int $now): array
	{
		if (! $this->useCache)
		{
			return $this->tracker->incrementCounter($key, $windowSeconds, $now);
		}

		$existing = $this->cache->get($key);
		if (
			! is_array($existing)
			|| ! isset($existing['hits'], $existing['resetAt'])
			|| (int) $existing['resetAt'] <= $now
		) {
			$state = [
				'hits' => 1,
				'resetAt' => $now + $windowSeconds,
			];
			$this->cache->set($key, $state, $windowSeconds);

			return $state;
		}

		$resetAt = (int) $existing['resetAt'];
		$state = [
			'hits' => (int) $existing['hits'] + 1,
			'resetAt' => $resetAt,
		];
		$ttl = max(1, $resetAt - $now);
		$this->cache->set($key, $state, $ttl);

		return $state;
	}
}
