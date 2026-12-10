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

use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use Aviat\Ion\Friend;

/**
 * @internal
 */
final class APITest extends AnimeClientTestCase
{
	public function testSortByName(): void
	{
		$model = new class extends \Aviat\AnimeClient\Model\API {
			public function doSort(&$data, $key)
			{
				$this->sortByName($data, $key);
			}
		};

		$data = [
			[
				'id' => '1',
				'anime' => ['title' => 'B'],
			],
			[
				'id' => '2',
				'anime' => ['title' => 'A'],
			],
		];

		$model->doSort($data, 'anime');

		$keys = array_keys($data);
		$this->assertEquals(['2', '1'], $keys);
		$this->assertEquals('A', $data['2']['anime']['title']);
	}
}
