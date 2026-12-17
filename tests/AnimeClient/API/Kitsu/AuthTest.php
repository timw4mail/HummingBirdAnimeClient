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

namespace Aviat\AnimeClient\Tests\API\Kitsu;

use Aviat\AnimeClient\API\Kitsu\Auth;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

#[AllowMockObjectsWithoutExpectations]
final class AuthTest extends AnimeClientTestCase
{
	protected Auth $auth;

	protected $kitsuModel;

	protected $segment;

	#[\Override]
	protected function setUp(): void
	{
		parent::setUp();

		$this->container->get('config')->set('kitsu_username', 'test_user');
		$this->container->get('cache')->clear();
		$this->segment = $this->container
			->get('session')
			->getSegment(\Aviat\AnimeClient\SESSION_SEGMENT);
		$this->segment->clear();

		$this->kitsuModel = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Model::class);
		$this->container->setInstance('kitsu-model', $this->kitsuModel);

		$this->auth = new Auth($this->container);
	}

	public function testAuthenticateSuccess(): void
	{
		$this->kitsuModel
			->expects($this->once())
			->method('authenticate')
			->willReturn([
				'access_token' => 'test_access_token',
				'refresh_token' => 'test_refresh_token',
				'expires_in' => 3600,
				'created_at' => time(),
			]);

		$this->assertTrue($this->auth->authenticate('password'));
		$this->assertTrue($this->auth->isAuthenticated());
		$this->assertEquals('test_access_token', $this->auth->getAuthToken());
	}

	public function testAuthenticateFailure(): void
	{
		$this->kitsuModel
			->expects($this->once())
			->method('authenticate')
			->willReturn(false);

		$this->assertFalse($this->auth->authenticate('password'));
		$this->assertFalse($this->auth->isAuthenticated());
	}

	public function testLogout(): void
	{
		$this->kitsuModel
			->expects($this->once())
			->method('authenticate')
			->willReturn([
				'access_token' => 'test_access_token',
				'refresh_token' => 'test_refresh_token',
				'expires_in' => 3600,
				'created_at' => time(),
			]);

		$this->auth->authenticate('password');
		$this->assertTrue($this->auth->isAuthenticated());

		$this->auth->logout();
		$this->container->get('cache')->clear();
		$this->assertFalse($this->auth->isAuthenticated());
	}

	public function testReAuthenticate(): void
	{
		$this->kitsuModel
			->expects($this->once())
			->method('reAuthenticate')
			->with('old_refresh_token')
			->willReturn([
				'access_token' => 'new_access_token',
				'refresh_token' => 'new_refresh_token',
				'expires_in' => 3600,
				'created_at' => time(),
			]);

		$this->segment->set('refresh_token', 'old_refresh_token');
		$this->assertTrue($this->auth->reAuthenticate());
		$this->assertEquals('new_access_token', $this->auth->getAuthToken());
	}

	public function testReAuthenticateNoToken(): void
	{
		$this->assertFalse($this->auth->reAuthenticate());
	}

	public function testStoreAuthFailure(): void
	{
		$friend = new \Aviat\Ion\Friend($this->auth);
		$this->assertFalse($friend->storeAuth(false));
	}

	public function testStoreAuthCacheFailure(): void
	{
		$cache = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
		$cache->method('setMultiple')->willReturn(false);
		$this->container->setInstance('cache', $cache);

		// Need to recreate auth because cache is set in constructor
		$auth = new Auth($this->container);
		$friend = new \Aviat\Ion\Friend($auth);

		$this->assertFalse($friend->storeAuth([
			'access_token' => 'foo',
			'refresh_token' => 'bar',
			'expires_in' => 3600,
			'created_at' => time(),
		]));
	}

	public function testUnauthorizedEvent(): void
	{
		$this->kitsuModel
			->expects($this->once())
			->method('reAuthenticate')
			->willReturn([
				'access_token' => 'new_access_token',
				'refresh_token' => 'new_refresh_token',
				'expires_in' => 3600,
				'created_at' => time(),
			]);

		$this->segment->set('refresh_token', 'old_refresh_token');
		\Aviat\Ion\Event::emit(\Aviat\Ion\Type\EventType::UNAUTHORIZED);

		$this->assertEquals('new_access_token', $this->auth->getAuthToken());
	}

	public function testAuthenticateIgnoresSkewedCreatedAt(): void
	{
		$this->kitsuModel
			->expects($this->once())
			->method('authenticate')
			->willReturn([
				'access_token' => 'test_access_token',
				'refresh_token' => 'test_refresh_token',
				'expires_in' => 3600,
				'created_at' => time() - 86400 * 10,
			]);

		$this->assertTrue($this->auth->authenticate('password'));
		$this->assertTrue($this->auth->isAuthenticated());
	}
}
