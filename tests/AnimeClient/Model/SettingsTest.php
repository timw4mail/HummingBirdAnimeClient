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

namespace Aviat\AnimeClient\Tests\Model;

use Aviat\AnimeClient\Model\Settings;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;

final class SettingsTest extends AnimeClientTestCase
{
	protected Settings $model;

	#[\Override]
	protected function setUp(): void
	{
		parent::setUp();
		$this->model = $this->container->get('settings-model');
	}

	public function testGetSettings(): void
	{
		$settings = $this->model->getSettings();
		$this->assertIsArray($settings);
	}

	public function testGetSettingsForm(): void
	{
		$form = $this->model->getSettingsForm();
		$this->assertIsArray($form);
	}

	public function testSaveSettingsFile(): void
	{
		$root = self::TEST_DATA_DIR;
		$this->container->get('config')->set('root', $root);
		$settingsPath = $root . '/app/config';
		if (! is_dir($settingsPath))
		{
			mkdir($settingsPath, 0777, true);
		}

		$this->assertTrue($this->model->saveSettingsFile([
			'config' => [
				'whose_list' => 'Test User',
				'root' => $root,
			],
		]));
		$this->assertFileExists($settingsPath . '/admin-override.toml');

		unlink($settingsPath . '/admin-override.toml');
		rmdir($settingsPath);
		rmdir($root . '/app');
	}

	public function testSaveSettingsFileError(): void
	{
		$this->container->get('config')->set('root', '/non/existent/path');
		$this->assertFalse($this->model->saveSettingsFile(['config' => ['foo' => 'bar']]));
	}

	public function testGetSettingsFormIncludesRateLimitSection(): void
	{
		$this->container->get('config')->set('rate_limit', [
			'enabled' => true,
			'global' => ['limit' => 100, 'window' => 30],
			'routes' => [
				'login.post' => ['limit' => 5, 'window' => 300],
			],
			'blocked_ips' => ['2a03:2800:f806::/48'],
			'trusted_proxies' => ['10.0.0.0/8'],
		]);

		$form = $this->model->getSettingsForm();

		$this->assertArrayHasKey('rate_limit', $form);
		$this->assertSame(['2a03:2800:f806::/48'], $form['rate_limit']['blocked_ips']['value']);
		$this->assertSame(100, $form['rate_limit']['global']['fields']['limit']['value']);
	}

	public function testSaveSettingsFileWithRateLimitSettings(): void
	{
		$root = self::TEST_DATA_DIR;
		$this->container->get('config')->set('root', $root);
		$settingsPath = $root . '/app/config';
		if (! is_dir($settingsPath))
		{
			mkdir($settingsPath, 0777, true);
		}

		$saved = $this->model->saveSettingsFile([
			'config' => [
				'whose_list' => 'Test User',
				'rate_limit' => [
					'enabled' => '1',
					'global' => ['limit' => '150', 'window' => '90'],
					'routes' => [
						'login.post' => ['limit' => '3', 'window' => '600'],
					],
					'blocked_ips' => "2a03:2800:f806::/48\n198.51.100.5",
					'trusted_proxies' => '',
				],
			],
		]);

		$this->assertTrue($saved);
		$overrideFile = $settingsPath . '/admin-override.toml';
		$this->assertFileExists($overrideFile);

		$parsed = \Aviat\AnimeClient\tomlToArray((string) file_get_contents($overrideFile));
		$this->assertTrue($parsed['rate_limit']['enabled']);
		$this->assertSame(150, $parsed['rate_limit']['global']['limit']);
		$this->assertSame(3, $parsed['rate_limit']['routes']['login.post']['limit']);
		$this->assertSame(['2a03:2800:f806::/48', '198.51.100.5'], $parsed['rate_limit']['blocked_ips']);
		$this->assertSame([], $parsed['rate_limit']['trusted_proxies']);

		unlink($overrideFile);
		rmdir($settingsPath);
		rmdir($root . '/app');
	}

	public function testSaveSettingsFileRejectsInvalidIpPattern(): void
	{
		$root = self::TEST_DATA_DIR;
		$this->container->get('config')->set('root', $root);

		$this->assertFalse($this->model->saveSettingsFile([
			'config' => [
				'rate_limit' => [
					'blocked_ips' => 'not-a-valid-ip/99',
				],
			],
		]));
	}
}
