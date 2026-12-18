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

namespace Aviat\AnimeClient\Tests\Controller;

use Aviat\AnimeClient\Controller\Settings as SettingsController;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
final class SettingsControllerTest extends AnimeClientTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		// Create Request/Response Objects
		$GLOBALS['_SERVER']['HTTP_REFERER'] = '';
		$this->setSuperGlobals([
			'_GET' => [],
			'_POST' => [],
			'_COOKIE' => [],
			'_SERVER' => $GLOBALS['_SERVER'],
			'_FILES' => [],
		]);
	}

	public function testIndex(): void
	{
		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Settings::class);
		$model
			->expects($this->once())
			->method('getSettingsForm')
			->willReturn([]);
		$this->container->setInstance('settings-model', $model);

		$controller = new SettingsController($this->container);

		ob_start();
		$controller->index();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testIndexRendersSecurityTab(): void
	{
		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$config = $this->container->get('config');
		$config->set('view_path', self::ROOT_DIR . '/app/views');
		$config->set('default_anime_list_path', 'watching');
		$config->set('default_manga_list_path', 'reading');
		$config->set('rate_limit', [
			'enabled' => true,
			'global' => ['limit' => 120, 'window' => 60],
			'routes' => [
				'login.post' => ['limit' => 5, 'window' => 300],
				'cache_purge' => ['limit' => 10, 'window' => 60],
			],
			'blocked_ips' => ['2a03:2800:f806::/48'],
			'trusted_proxies' => [],
		]);

		$controller = new SettingsController($this->container);

		ob_start();
		try
		{
			$controller->index();
			$output = (string) ob_get_contents();
		}
		finally
		{
			ob_end_clean();
		}

		$this->assertStringContainsString('<h3>Security</h3>', $output);
		$this->assertStringContainsString('config[rate_limit][blocked_ips]', $output);
		$this->assertStringContainsString('2a03:2800:f806::/48', $output);
		$this->assertStringContainsString('config[rate_limit][global][limit]', $output);
		$this->assertStringContainsString('config[rate_limit][routes][login.post][limit]', $output);
	}

	public function testUpdate(): void
	{
		$this->setSuperGlobals(['_POST' => ['config' => []]]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Settings::class);
		$model
			->expects($this->once())
			->method('saveSettingsFile')
			->willReturn(true);
		$this->container->setInstance('settings-model', $model);

		$controller = new SettingsController($this->container);

		ob_start();
		$controller->update();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testUpdateFailure(): void
	{
		$this->setSuperGlobals(['_POST' => ['config' => []]]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Settings::class);
		$model
			->expects($this->once())
			->method('saveSettingsFile')
			->willReturn(false);
		$this->container->setInstance('settings-model', $model);

		$controller = new SettingsController($this->container);

		ob_start();
		$controller->update();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAnilistCallbackNoCode(): void
	{
		$this->setSuperGlobals(['_GET' => ['code' => '']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$anilistModel = $this->createMock(\Aviat\AnimeClient\API\Anilist\Model::class);
		$anilistModel->method('authenticate')->willReturn([]);
		$this->container->setInstance('anilist-model', $anilistModel);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Settings::class);
		$model->method('getSettings')->willReturn(['anilist' => [], 'config' => []]);
		$this->container->setInstance('settings-model', $model);

		$controller = new SettingsController($this->container);

		ob_start();
		$controller->anilistCallback();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAnilistCallbackFailure(): void
	{
		$this->setSuperGlobals(['_GET' => ['code' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$anilistModel = $this->createMock(\Aviat\AnimeClient\API\Anilist\Model::class);
		$anilistModel
			->expects($this->once())
			->method('authenticate')
			->willReturn([]);
		$this->container->setInstance('anilist-model', $anilistModel);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Settings::class);
		$model->method('getSettings')->willReturn(['anilist' => [], 'config' => []]);
		$this->container->setInstance('settings-model', $model);

		$controller = new SettingsController($this->container);

		ob_start();
		$controller->anilistCallback();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAnilistCallback(): void
	{
		$this->setSuperGlobals(['_GET' => ['code' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$anilistModel = $this->createMock(\Aviat\AnimeClient\API\Anilist\Model::class);
		$anilistModel
			->expects($this->once())
			->method('authenticate')
			->with('123', 'https://localhost/anilist-oauth')
			->willReturn(['access_token' => 'foo', 'expires_in' => 3600, 'refresh_token' => 'bar']);
		$this->container->setInstance('anilist-model', $anilistModel);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Settings::class);
		$model->method('getSettings')->willReturn(['anilist' => [], 'config' => []]);
		$model
			->expects($this->once())
			->method('saveSettingsFile')
			->willReturn(true);
		$this->container->setInstance('settings-model', $model);

		$controller = new SettingsController($this->container);

		ob_start();
		$controller->anilistCallback();
		ob_end_clean();

		$this->assertTrue(true);
	}
}
