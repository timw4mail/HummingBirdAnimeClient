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

use Aviat\AnimeClient\Security\IpMatcher;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class IpMatcherTest extends TestCase
{
	public function testMatchesExactIpv4AndIpv6(): void
	{
		$this->assertTrue(IpMatcher::matches('198.51.100.1', '198.51.100.1'));
		$this->assertTrue(IpMatcher::matches('2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1'));
		$this->assertFalse(IpMatcher::matches('198.51.100.2', '198.51.100.1'));
		$this->assertFalse(IpMatcher::matches('198.51.100.1', ''));
	}

	public function testMatchesIpv6PrefixCidr(): void
	{
		$cidr = '2a03:2800:f806::/48';

		$this->assertTrue(IpMatcher::matches('2a03:2800:f806::1', $cidr));
		$this->assertTrue(IpMatcher::matches('2a03:2800:f806:1234:5678:9abc:def0:1', $cidr));
		$this->assertTrue(IpMatcher::matches('2a03:2800:f806:ffff:ffff:ffff:ffff:ffff', $cidr));

		$this->assertFalse(IpMatcher::matches('2a03:2800:f805::1', $cidr));
		$this->assertFalse(IpMatcher::matches('2a03:2800:f807::1', $cidr));
		$this->assertFalse(IpMatcher::matches('198.51.100.1', $cidr));
	}

	public function testMatchesAnyAndNonByteAlignedCidr(): void
	{
		$patterns = ['10.0.0.0/8', '192.168.1.0/25', '2a03:2800:f806::/48'];

		$this->assertTrue(IpMatcher::matchesAny('192.168.1.127', $patterns));
		$this->assertFalse(IpMatcher::matchesAny('192.168.1.128', $patterns));
		$this->assertTrue(IpMatcher::matchesAny('2a03:2800:f806:abcd::42', $patterns));
	}

	public function testIsValidPattern(): void
	{
		$this->assertTrue(IpMatcher::isValidPattern('198.51.100.1'));
		$this->assertTrue(IpMatcher::isValidPattern('2a03:2800:f806::/48'));
		$this->assertTrue(IpMatcher::isValidPattern('10.0.0.0/8'));

		$this->assertFalse(IpMatcher::isValidPattern(''));
		$this->assertFalse(IpMatcher::isValidPattern('not-an-ip'));
		$this->assertFalse(IpMatcher::isValidPattern('192.168.1.0/33'));
		$this->assertFalse(IpMatcher::isValidPattern('2a03:2800:f806::/129'));
		$this->assertFalse(IpMatcher::isValidPattern('2a03:2800:f806::/abc'));
	}
}
