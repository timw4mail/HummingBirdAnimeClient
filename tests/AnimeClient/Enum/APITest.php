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

namespace Aviat\AnimeClient\Tests\Enum;

use Aviat\AnimeClient\Enum\API;
use PHPUnit\Framework\TestCase;

final class APITest extends TestCase
{
	public function testEnumValues(): void
	{
		$this->assertEquals('anilist', API::ANILIST->value);
		$this->assertEquals('kitsu', API::KITSU->value);
	}

	public function testGetConstList(): void
	{
		$expected = ['ANILIST', 'KITSU'];
		$this->assertEquals($expected, API::getConstList());
	}
}
