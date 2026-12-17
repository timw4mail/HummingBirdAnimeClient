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

namespace Aviat\AnimeClient\Tests\Security;

use Aviat\AnimeClient\Security\IpTracker;
use Aviat\AnimeClient\Security\RateLimiter;
use Aviat\Banker\Teller;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class RateLimiterTest extends TestCase
{
	public function testEnforcesRouteAndGlobalLimitsWithSqliteFallback(): void
	{
		$cache = new Teller(['driver' => 'null', 'connection' => []]);
		$tracker = new IpTracker(':memory:');
		$limiter = new RateLimiter(
			$cache,
			$tracker,
			[
				'global' => ['limit' => 5, 'window' => 60],
				'routes' => [
					'login.post' => ['limit' => 2, 'window' => 300],
				],
			],
			useCache: false,
		);

		$r1 = $limiter->check('198.51.100.1', 'login.post', 1000);
		$r2 = $limiter->check('198.51.100.1', 'login.post', 1001);
		$r3 = $limiter->check('198.51.100.1', 'login.post', 1002);

		$this->assertTrue($r1->allowed);
		$this->assertSame(1, $r1->remaining);
		$this->assertTrue($r2->allowed);
		$this->assertSame(0, $r2->remaining);
		$this->assertFalse($r3->allowed);
		$this->assertSame('route:login.post', $r3->bucket);
		$this->assertSame(298, $r3->retryAfter);

		// Different route still allowed under global limit
		$other = $limiter->check('198.51.100.1', 'anime.list', 1003);
		$this->assertTrue($other->allowed);
	}

	public function testEnforcesLimitsWithPsr16CacheBackend(): void
	{
		$cache = new class implements \Psr\SimpleCache\CacheInterface {
			/** @var array<string, mixed> */
			private array $store = [];

			public function get(string $key, mixed $default = null): mixed
			{
				return $this->store[$key] ?? $default;
			}

			public function set(string $key, mixed $value, null|int|\DateInterval $ttl = null): bool
			{
				$this->store[$key] = $value;

				return true;
			}

			public function delete(string $key): bool
			{
				unset($this->store[$key]);

				return true;
			}

			public function clear(): bool
			{
				$this->store = [];

				return true;
			}

			public function getMultiple(iterable $keys, mixed $default = null): iterable
			{
				return [];
			}

			public function setMultiple(iterable $values, null|int|\DateInterval $ttl = null): bool
			{
				return true;
			}

			public function deleteMultiple(iterable $keys): bool
			{
				return true;
			}

			public function has(string $key): bool
			{
				return array_key_exists($key, $this->store);
			}
		};

		$tracker = new IpTracker(':memory:');
		$limiter = new RateLimiter(
			$cache,
			$tracker,
			[
				'global' => ['limit' => 2, 'window' => 60],
			],
			useCache: true,
		);

		$this->assertTrue($limiter->check('203.0.113.9', null, 2000)->allowed);
		$this->assertTrue($limiter->check('203.0.113.9', null, 2010)->allowed);
		$blocked = $limiter->check('203.0.113.9', null, 2020);

		$this->assertFalse($blocked->allowed);
		$this->assertFalse($blocked->blocked);
		$this->assertSame('global', $blocked->bucket);
		$this->assertSame(40, $blocked->retryAfter);
	}

	public function testBlocksConfiguredIpRangesImmediately(): void
	{
		$cache = new Teller(['driver' => 'null', 'connection' => []]);
		$tracker = new IpTracker(':memory:');
		$limiter = new RateLimiter(
			$cache,
			$tracker,
			[
				'global' => ['limit' => 5, 'window' => 60],
				'blocked_ips' => [
					'2a03:2800:f806::/48',
					'198.51.100.99',
				],
			],
			useCache: false,
		);

		$blockedRange = $limiter->check('2a03:2800:f806:1234::5', 'anime.list', 3000);
		$this->assertFalse($blockedRange->allowed);
		$this->assertTrue($blockedRange->blocked);
		$this->assertSame('blocked', $blockedRange->bucket);
		$this->assertSame(0, $blockedRange->limit);
		$this->assertSame(0, $blockedRange->remaining);

		$blockedExact = $limiter->check('198.51.100.99', null, 3000);
		$this->assertFalse($blockedExact->allowed);
		$this->assertTrue($blockedExact->blocked);

		$allowed = $limiter->check('2a03:2800:f807::1', null, 3000);
		$this->assertTrue($allowed->allowed);
		$this->assertFalse($allowed->blocked);
	}
}
