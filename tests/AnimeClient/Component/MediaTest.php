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

use Aviat\AnimeClient\Component\Media;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;

final class MediaTest extends AnimeClientTestCase
{
	public function testInvoke(): void
	{
		$component = new Media();
		$component->setContainer($this->container);

		$output = $component(['Title 1', 'Title 2'], '/media/test', 'test.jpg');
		$this->assertStringContainsString('Title 1', $output);
		$this->assertStringContainsString('Title 2', $output);
		$this->assertStringContainsString('/media/test', $output);
		$this->assertStringContainsString('test.jpg', $output);
	}
}
