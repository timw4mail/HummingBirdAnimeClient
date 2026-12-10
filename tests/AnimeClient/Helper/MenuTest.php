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

namespace Aviat\AnimeClient\Tests\Helper;

use Aviat\AnimeClient\Helper\Menu;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;

/**
 * @internal
 */
final class MenuTest extends AnimeClientTestCase
{
	public function testMenu(): void
	{
		$menu = new Menu();
		$menu->setContainer($this->container);

		$this->container->get('config')->set('menus', [
			'test' => [
				'route_prefix' => '',
				'items' => [
					'foo' => 'bar',
				],
			],
		]);

		$html = $menu('test');
		$this->assertStringContainsString('Foo', $html);
		$this->assertStringContainsString('/bar', $html);
	}
}
