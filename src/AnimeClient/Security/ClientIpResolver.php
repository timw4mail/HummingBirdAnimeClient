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

use Psr\Http\Message\ServerRequestInterface;

/**
 * Resolves the client IP address from a request, optionally honoring X-Forwarded-For
 * only when the immediate peer (REMOTE_ADDR) is a configured trusted proxy.
 */
final class ClientIpResolver
{
	/**
	 * @param list<string> $trustedProxies Exact IPs or CIDR ranges
	 */
	public function __construct(
		private readonly array $trustedProxies = [],
	) {}

	public function resolve(ServerRequestInterface $request): string
	{
		$serverParams = $request->getServerParams();
		$remoteAddr = is_string($serverParams['REMOTE_ADDR'] ?? null)
			? trim($serverParams['REMOTE_ADDR'])
			: '';

		$validRemote = filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false ? $remoteAddr : '0.0.0.0';

		if ($this->trustedProxies === [] || ! IpMatcher::matchesAny($validRemote, $this->trustedProxies))
		{
			return $validRemote;
		}

		$forwardedHeader = $request->getHeaderLine('X-Forwarded-For');
		if ($forwardedHeader === '')
		{
			return $validRemote;
		}

		$parts = array_reverse(array_map('trim', explode(',', $forwardedHeader)));
		foreach ($parts as $candidate)
		{
			if (filter_var($candidate, FILTER_VALIDATE_IP) === false)
			{
				continue;
			}

			if (! IpMatcher::matchesAny($candidate, $this->trustedProxies))
			{
				return $candidate;
			}
		}

		return $validRemote;
	}
}
