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

use Aviat\AnimeClient\Security\ClientIpResolver;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class ClientIpResolverTest extends TestCase
{
	public function testResolvesRemoteAddrDirectlyWhenNoTrustedProxies(): void
	{
		$resolver = new ClientIpResolver();
		$request = new ServerRequest(
			serverParams: ['REMOTE_ADDR' => '203.0.113.10'],
			headers: ['X-Forwarded-For' => '198.51.100.5'],
		);

		$this->assertSame('203.0.113.10', $resolver->resolve($request));
	}

	public function testIgnoresXForwardedForFromUntrustedProxy(): void
	{
		$resolver = new ClientIpResolver(['10.0.0.0/8']);
		$request = new ServerRequest(
			serverParams: ['REMOTE_ADDR' => '203.0.113.10'],
			headers: ['X-Forwarded-For' => '198.51.100.5'],
		);

		$this->assertSame('203.0.113.10', $resolver->resolve($request));
	}

	public function testExtractsClientIpFromTrustedProxyCidr(): void
	{
		$resolver = new ClientIpResolver(['10.0.0.0/8', '172.16.0.1']);
		$request = new ServerRequest(
			serverParams: ['REMOTE_ADDR' => '10.1.2.3'],
			headers: ['X-Forwarded-For' => '198.51.100.5, 172.16.0.1'],
		);

		$this->assertSame('198.51.100.5', $resolver->resolve($request));
	}

	public function testSupportsIpv6TrustedProxyCidr(): void
	{
		$resolver = new ClientIpResolver(['fd00::/8']);
		$request = new ServerRequest(
			serverParams: ['REMOTE_ADDR' => 'fd12::1'],
			headers: ['X-Forwarded-For' => '2001:db8::42'],
		);

		$this->assertSame('2001:db8::42', $resolver->resolve($request));
	}

	public function testFallsBackToZeroIpWhenRemoteAddrMissing(): void
	{
		$resolver = new ClientIpResolver();
		$request = new ServerRequest();

		$this->assertSame('0.0.0.0', $resolver->resolve($request));
	}
}
