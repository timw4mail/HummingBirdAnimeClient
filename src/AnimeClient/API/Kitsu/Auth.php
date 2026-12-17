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

namespace Aviat\AnimeClient\API\Kitsu;

use Aura\Session\Segment;
use Aviat\AnimeClient\API\CacheTrait;
use Aviat\AnimeClient\Kitsu as K;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Event;
use Aviat\Ion\Type\EventType;

use const Aviat\AnimeClient\SESSION_SEGMENT;

/**
 * Kitsu API Authentication
 */
final class Auth
{
	use CacheTrait;

	use ContainerAware;

	/**
	 * Anime API Model
	 */
	private Model $model;

	/**
	 * Session object
	 */
	private Segment $segment;

	/**
	 * Constructor
	 */
	public function __construct(ContainerInterface $container)
	{
		$this->setContainer($container);
		$this->setCache($container->get('cache'));
		$this->segment = $container->get('session')
			->getSegment(SESSION_SEGMENT);
		$this->model = $container->get('kitsu-model');

		Event::on(EventType::UNAUTHORIZED, $this->reAuthenticate(...));
	}

	/**
	 * Make the appropriate authentication call,
	 * and save the resulting auth token if successful
	 */
	public function authenticate(
		#[\SensitiveParameter]
		string $password,
	): bool {
		$config = $this->container->get('config');
		$username = $config->get('kitsu_username');

		$auth = $this->model->authenticate($username, $password);

		return $this->storeAuth($auth);
	}

	/**
	 * Make the call to re-authenticate with the existing refresh token
	 */
	public function reAuthenticate(null|string $refreshToken = null): bool
	{
		$refreshToken ??= $this->getRefreshToken();

		if ($refreshToken === '' || $refreshToken === null)
		{
			return false;
		}

		$auth = $this->model->reAuthenticate($refreshToken);

		return $this->storeAuth($auth);
	}

	/**
	 * Check whether the current user is authenticated
	 */
	public function isAuthenticated(): bool
	{
		$token = $this->getAuthToken();
		if ($token === null || $token === '')
		{
			return false;
		}

		$expires = $this->getAuthTokenExpires();
		if ($expires !== null && $expires > 0 && time() >= $expires)
		{
			return false;
		}

		return true;
	}

	/**
	 * Clear authentication values
	 */
	public function logout(): void
	{
		$this->segment->clear();
		$this->cache->deleteMultiple([
			K::AUTH_TOKEN_CACHE_KEY,
			K::AUTH_TOKEN_EXP_CACHE_KEY,
			K::AUTH_TOKEN_REFRESH_CACHE_KEY,
		]);
	}

	/**
	 * Retrieve the authentication token from the session
	 */
	public function getAuthToken(): null|string
	{
		if (PHP_SAPI === 'cli')
		{
			return $this->segment->get('auth_token') ?? $this->cache->get(K::AUTH_TOKEN_CACHE_KEY);
		}

		return $this->segment->get('auth_token');
	}

	/**
	 * Retrieve the refresh token
	 */
	private function getRefreshToken(): null|string
	{
		if (PHP_SAPI === 'cli')
		{
			return (
				$this->segment->get('refresh_token') ?? $this->cache->get(K::AUTH_TOKEN_REFRESH_CACHE_KEY)
			);
		}

		return $this->segment->get('refresh_token');
	}

	/**
	 * Retrieve the token expiration timestamp
	 */
	private function getAuthTokenExpires(): null|int
	{
		$expires = PHP_SAPI === 'cli'
			? ($this->segment->get('auth_token_expires') ?? $this->cache->get(K::AUTH_TOKEN_EXP_CACHE_KEY))
			: $this->segment->get('auth_token_expires');

		return is_numeric($expires) ? (int) $expires : null;
	}

	/**
	 * Save the new authentication information
	 *
	 * @param array<string, mixed>|false $auth
	 */
	private function storeAuth(array|false $auth): bool
	{
		if ($auth === false)
		{
			return false;
		}

		if (! isset($auth['access_token'], $auth['refresh_token'], $auth['expires_in']))
		{
			$this->container->getLogger()?->warning('Kitsu authentication response missing required token fields', [
				'keys' => array_keys($auth),
			]);

			return false;
		}

		// Compute expiration from local time() + expires_in to avoid clock-skew issues with remote created_at
		$expire_time = time() + (int) $auth['expires_in'];

		// Set the token in the cache for command line operations
		// Set the token expiration in the cache
		// Set the refresh token in the cache
		$saved = $this->cache->setMultiple([
			K::AUTH_TOKEN_CACHE_KEY => $auth['access_token'],
			K::AUTH_TOKEN_EXP_CACHE_KEY => $expire_time,
			K::AUTH_TOKEN_REFRESH_CACHE_KEY => $auth['refresh_token'],
		]);

		// Set the session values
		if (! $saved)
		{
			$this->container->getLogger()?->error('Failed to store Kitsu authentication tokens in cache');

			return false;
		}

		$this->segment->set('auth_token', $auth['access_token']);
		$this->segment->set('auth_token_expires', $expire_time);
		$this->segment->set('refresh_token', $auth['refresh_token']);

		return true;
	}
}

// End of KitsuAuth.php
