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

namespace Aviat\AnimeClient\Tests\Component;

use Aviat\AnimeClient\Component\Character;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;

final class CharacterTest extends AnimeClientTestCase
{
	public function testInvoke(): void
	{
		$component = new Character();
		$component->setContainer($this->container);

		$output = $component('Test Character', '/character/test', 'test.jpg');
		$this->assertStringContainsString('Test Character', $output);
		$this->assertStringContainsString('/character/test', $output);
		$this->assertStringContainsString('test.jpg', $output);
	}
}
