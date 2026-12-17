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

use PDO;

/**
 * Persists per-IP access history and provides a SQLite fallback counter store
 * when the application cache driver is set to 'null'.
 */
final class IpTracker
{
	private PDO $pdo;

	public function __construct(string $dbPath)
	{
		if ($dbPath !== ':memory:')
		{
			$dir = dirname($dbPath);
			if (! is_dir($dir))
			{
				mkdir($dir, 0o775, true);
			}
		}

		$this->pdo = new PDO("sqlite:{$dbPath}");
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->pdo->exec('PRAGMA busy_timeout = 3000');

		$this->initSchema();
	}

	/**
	 * Record a request hit for an IP address.
	 */
	public function recordHit(
		string $ip,
		string $path,
		string $userAgent = '',
		bool $blocked = false,
		null|int $now = null,
	): void {
		$now ??= time();
		$blockedIncrement = $blocked ? 1 : 0;
		$blockedAt = $blocked ? $now : null;

		$stmt = $this->pdo->prepare(
			'INSERT INTO ip_tracking (
				ip, first_seen, last_seen, request_count, blocked_count, last_blocked_at, last_path, last_user_agent
			) VALUES (
				:ip, :first_seen, :last_seen, 1, :blocked_count, :last_blocked_at, :last_path, :last_user_agent
			)
			ON CONFLICT(ip) DO UPDATE SET
				last_seen = excluded.last_seen,
				request_count = ip_tracking.request_count + 1,
				blocked_count = ip_tracking.blocked_count + excluded.blocked_count,
				last_blocked_at = COALESCE(excluded.last_blocked_at, ip_tracking.last_blocked_at),
				last_path = excluded.last_path,
				last_user_agent = excluded.last_user_agent',
		);

		$stmt->execute([
			':ip' => $ip,
			':first_seen' => $now,
			':last_seen' => $now,
			':blocked_count' => $blockedIncrement,
			':last_blocked_at' => $blockedAt,
			':last_path' => mb_substr($path, 0, 512),
			':last_user_agent' => mb_substr($userAgent, 0, 512),
		]);
	}

	/**
	 * Atomically increment a fixed-window rate-limit counter in SQLite.
	 *
	 * @return array{hits: int, resetAt: int}
	 */
	public function incrementCounter(string $key, int $windowSeconds, null|int $now = null): array
	{
		$now ??= time();
		$resetAt = $now + $windowSeconds;

		$this->pdo->beginTransaction();

		try
		{
			$select = $this->pdo->prepare(
				'SELECT hits, expires_at FROM rate_limit_counters WHERE bucket_key = :key',
			);
			$select->execute([':key' => $key]);
			$row = $select->fetch(PDO::FETCH_ASSOC);

			if (! is_array($row) || (int) $row['expires_at'] <= $now)
			{
				$hits = 1;
				$upsert = $this->pdo->prepare(
					'INSERT INTO rate_limit_counters (bucket_key, hits, expires_at)
					VALUES (:key, :hits, :expires_at)
					ON CONFLICT(bucket_key) DO UPDATE SET
						hits = excluded.hits,
						expires_at = excluded.expires_at',
				);
				$upsert->execute([
					':key' => $key,
					':hits' => $hits,
					':expires_at' => $resetAt,
				]);
			}
			else
			{
				$hits = (int) $row['hits'] + 1;
				$resetAt = (int) $row['expires_at'];
				$update = $this->pdo->prepare(
					'UPDATE rate_limit_counters SET hits = :hits WHERE bucket_key = :key',
				);
				$update->execute([
					':hits' => $hits,
					':key' => $key,
				]);
			}

			$this->pdo->commit();
		}
		catch (\Throwable $e)
		{
			if ($this->pdo->inTransaction())
			{
				$this->pdo->rollBack();
			}

			throw $e;
		}

		return [
			'hits' => $hits,
			'resetAt' => $resetAt,
		];
	}

	/**
	 * Retrieve tracked IP statistics ordered by most recently seen.
	 *
	 * @return list<array{
	 *     ip: string,
	 *     first_seen: int,
	 *     last_seen: int,
	 *     request_count: int,
	 *     blocked_count: int,
	 *     last_blocked_at: int|null,
	 *     last_path: string,
	 *     last_user_agent: string
	 * }>
	 */
	public function getStats(bool $blockedOnly = false, int $limit = 50): array
	{
		$where = $blockedOnly ? 'WHERE blocked_count > 0' : '';
		$stmt = $this->pdo->prepare(
			"SELECT ip, first_seen, last_seen, request_count, blocked_count, last_blocked_at, last_path, last_user_agent
			FROM ip_tracking
			{$where}
			ORDER BY last_seen DESC
			LIMIT :limit",
		);
		$stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
		$stmt->execute();

		$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
		$result = [];

		foreach ($rows as $row)
		{
			$result[] = [
				'ip' => (string) $row['ip'],
				'first_seen' => (int) $row['first_seen'],
				'last_seen' => (int) $row['last_seen'],
				'request_count' => (int) $row['request_count'],
				'blocked_count' => (int) $row['blocked_count'],
				'last_blocked_at' => $row['last_blocked_at'] !== null ? (int) $row['last_blocked_at'] : null,
				'last_path' => (string) $row['last_path'],
				'last_user_agent' => (string) $row['last_user_agent'],
			];
		}

		return $result;
	}

	/**
	 * Clear tracked IP history (and counters for that IP, or all if null).
	 */
	public function clear(null|string $ip = null): void
	{
		if ($ip === null)
		{
			$this->pdo->exec('DELETE FROM ip_tracking');
			$this->pdo->exec('DELETE FROM rate_limit_counters');

			return;
		}

		$stmt = $this->pdo->prepare('DELETE FROM ip_tracking WHERE ip = :ip');
		$stmt->execute([':ip' => $ip]);
	}

	private function initSchema(): void
	{
		$this->pdo->exec(
			'CREATE TABLE IF NOT EXISTS ip_tracking (
				ip TEXT PRIMARY KEY,
				first_seen INTEGER NOT NULL,
				last_seen INTEGER NOT NULL,
				request_count INTEGER NOT NULL DEFAULT 0,
				blocked_count INTEGER NOT NULL DEFAULT 0,
				last_blocked_at INTEGER NULL,
				last_path TEXT NOT NULL DEFAULT \'\',
				last_user_agent TEXT NOT NULL DEFAULT \'\'
			)',
		);

		$this->pdo->exec(
			'CREATE TABLE IF NOT EXISTS rate_limit_counters (
				bucket_key TEXT PRIMARY KEY,
				hits INTEGER NOT NULL,
				expires_at INTEGER NOT NULL
			)',
		);
	}
}
