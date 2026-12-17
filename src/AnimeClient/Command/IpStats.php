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

namespace Aviat\AnimeClient\Command;

use Aviat\AnimeClient\Security\IpTracker;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;

/**
 * Inspect or clear tracked IP address statistics
 */
final class IpStats extends BaseCommand
{
	/**
	 * Display tracked IP statistics, or clear them with --clear / -c.
	 *
	 * @param array<mixed> $args
	 * @param array<mixed> $options
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	#[\Override]
	public function execute(array $args, array $options = []): void
	{
		$this->setContainer($this->setupContainer());

		/** @var IpTracker $tracker */
		$tracker = $this->container->get('ip-tracker');

		if (isset($options['clear']) || isset($options['c']))
		{
			$ip = isset($args[0]) && is_string($args[0]) ? $args[0] : null;
			$tracker->clear($ip);
			$this->echoBox($ip !== null ? "Cleared IP tracking data for {$ip}." : 'Cleared all IP tracking data.');

			return;
		}

		$blockedOnly = isset($options['blocked-only']) || isset($options['b']);
		$limit = isset($options['limit']) && is_numeric($options['limit']) ? (int) $options['limit'] : 50;
		$rows = $tracker->getStats($blockedOnly, $limit);

		if ($rows === [])
		{
			$this->echoBox('No tracked IP records found.');

			return;
		}

		$headers = ['IP', 'Requests', 'Blocked', 'Last Seen', 'Last Path'];
		$tableRows = [];
		foreach ($rows as $row)
		{
			$tableRows[] = [
				$row['ip'],
				(string) $row['request_count'],
				(string) $row['blocked_count'],
				date('Y-m-d H:i:s', $row['last_seen']),
				$row['last_path'],
			];
		}

		$widths = array_map('strlen', $headers);
		foreach ($tableRows as $line)
		{
			foreach ($line as $i => $cell)
			{
				$widths[$i] = max($widths[$i], strlen($cell));
			}
		}

		$formatRow = static function (array $cols) use ($widths): string {
			$padded = [];
			foreach ($cols as $i => $col)
			{
				$padded[] = str_pad($col, $widths[$i]);
			}

			return implode('  ', $padded);
		};

		$this->writeln($formatRow($headers));
		$this->writeln(implode('  ', array_map(static fn (int $w): string => str_repeat('-', $w), $widths)));
		foreach ($tableRows as $line)
		{
			$this->writeln($formatRow($line));
		}
	}
}
