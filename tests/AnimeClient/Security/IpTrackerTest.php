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
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class IpTrackerTest extends TestCase
{
	public function testRecordsHitsAndBlockedCounts(): void
	{
		$tracker = new IpTracker(':memory:');
		$tracker->recordHit('198.51.100.1', '/anime/watching', 'Agent/1.0', false, 1000);
		$tracker->recordHit('198.51.100.1', '/login', 'Agent/1.0', true, 1005);
		$tracker->recordHit('203.0.113.5', '/manga/reading', 'Agent/2.0', false, 1010);

		$all = $tracker->getStats();
		$this->assertCount(2, $all);
		$this->assertSame('203.0.113.5', $all[0]['ip']);
		$this->assertSame(1, $all[0]['request_count']);
		$this->assertSame(0, $all[0]['blocked_count']);

		$blockedOnly = $tracker->getStats(blockedOnly: true);
		$this->assertCount(1, $blockedOnly);
		$this->assertSame('198.51.100.1', $blockedOnly[0]['ip']);
		$this->assertSame(2, $blockedOnly[0]['request_count']);
		$this->assertSame(1, $blockedOnly[0]['blocked_count']);
		$this->assertSame(1005, $blockedOnly[0]['last_blocked_at']);
		$this->assertSame('/login', $blockedOnly[0]['last_path']);
	}

	public function testClearSpecificAndAllIps(): void
	{
		$tracker = new IpTracker(':memory:');
		$tracker->recordHit('198.51.100.1', '/a', '', false, 1000);
		$tracker->recordHit('203.0.113.5', '/b', '', false, 1001);

		$tracker->clear('198.51.100.1');
		$this->assertCount(1, $tracker->getStats());

		$tracker->clear();
		$this->assertCount(0, $tracker->getStats());
	}

	public function testIncrementCounterResetsAfterWindowExpires(): void
	{
		$tracker = new IpTracker(':memory:');

		$first = $tracker->incrementCounter('bucket:ip', 60, 1000);
		$second = $tracker->incrementCounter('bucket:ip', 60, 1030);
		$afterReset = $tracker->incrementCounter('bucket:ip', 60, 1061);

		$this->assertSame(1, $first['hits']);
		$this->assertSame(1060, $first['resetAt']);
		$this->assertSame(2, $second['hits']);
		$this->assertSame(1060, $second['resetAt']);
		$this->assertSame(1, $afterReset['hits']);
		$this->assertSame(1121, $afterReset['resetAt']);
	}
}
