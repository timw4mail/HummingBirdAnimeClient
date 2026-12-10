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

use Aviat\AnimeClient\Component\VerticalTabs;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;

final class VerticalTabsTest extends AnimeClientTestCase
{
	public function testInvoke(): void
	{
		$component = new VerticalTabs();
		$component->setContainer($this->container);

		$tabData = [
			'Label 1' => ['data' => 'content 1'],
			'Label 2' => ['data' => 'content 2'],
		];
		$cb = fn ($data) => "<div>{$data['data']}</div>";

		$output = $component('test-vtabs', $tabData, $cb);
		$this->assertStringContainsString('content 1', $output);
		$this->assertStringContainsString('content 2', $output);
		$this->assertStringContainsString('Label 1', $output);
		$this->assertStringContainsString('Label 2', $output);
	}
}
