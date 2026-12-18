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
 * Matches IPv4 and IPv6 addresses against exact IPs or CIDR ranges.
 */
final class IpMatcher
{
	/**
	 * Check whether an IP matches any pattern in the list (exact IP or CIDR).
	 *
	 * @param list<string> $patterns
	 */
	public static function matchesAny(string $ip, array $patterns): bool
	{
		foreach ($patterns as $pattern)
		{
			if (self::matches($ip, $pattern))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether an IP matches a single exact IP or CIDR range.
	 */
	public static function matches(string $ip, string $pattern): bool
	{
		$pattern = trim($pattern);
		if ($pattern === '')
		{
			return false;
		}

		if (str_contains($pattern, '/'))
		{
			return self::matchesCidr($ip, $pattern);
		}

		if ($pattern === $ip)
		{
			return true;
		}

		$ipBin = inet_pton($ip);
		$patternBin = inet_pton($pattern);

		return $ipBin !== false && $patternBin !== false && $ipBin === $patternBin;
	}

	/**
	 * Check whether an IP or CIDR pattern is syntactically valid.
	 */
	public static function isValidPattern(string $pattern): bool
	{
		$pattern = trim($pattern);
		if ($pattern === '')
		{
			return false;
		}

		if (! str_contains($pattern, '/'))
		{
			return filter_var($pattern, FILTER_VALIDATE_IP) !== false;
		}

		$parts = explode('/', $pattern, 2);
		if (count($parts) !== 2)
		{
			return false;
		}

		[$subnet, $prefixLengthStr] = $parts;
		if (! ctype_digit($prefixLengthStr))
		{
			return false;
		}

		$subnetBin = inet_pton($subnet);
		if ($subnetBin === false)
		{
			return false;
		}

		$prefixLength = (int) $prefixLengthStr;

		return $prefixLength >= 0 && $prefixLength <= strlen($subnetBin) * 8;
	}

	/**
	 * Check whether an IP falls within a CIDR subnet.
	 */
	public static function matchesCidr(string $ip, string $cidr): bool
	{
		$parts = explode('/', $cidr, 2);
		if (count($parts) !== 2)
		{
			return false;
		}

		[$subnet, $prefixLengthStr] = $parts;
		if (! is_numeric($prefixLengthStr))
		{
			return false;
		}

		$ipBin = inet_pton($ip);
		$subnetBin = inet_pton($subnet);
		if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin))
		{
			return false;
		}

		$prefixLength = (int) $prefixLengthStr;
		$maxBits = strlen($ipBin) * 8;
		if ($prefixLength < 0 || $prefixLength > $maxBits)
		{
			return false;
		}

		$fullBytes = intdiv($prefixLength, 8);
		$remainderBits = $prefixLength % 8;

		if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes))
		{
			return false;
		}

		if ($remainderBits === 0)
		{
			return true;
		}

		$mask = (0xFF << (8 - $remainderBits)) & 0xFF;

		return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
	}
}
