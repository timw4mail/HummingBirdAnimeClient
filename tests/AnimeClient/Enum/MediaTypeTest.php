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

use Aviat\AnimeClient\Enum\MediaType;
use PHPUnit\Framework\TestCase;

final class MediaTypeTest extends TestCase
{
	public function testEnumValues(): void
	{
		$this->assertEquals('anime', MediaType::ANIME->value);
		$this->assertEquals('drama', MediaType::DRAMA->value);
		$this->assertEquals('manga', MediaType::MANGA->value);
	}

	public function testGetConstList(): void
	{
		$expected = ['ANIME', 'DRAMA', 'MANGA'];
		$this->assertEquals($expected, MediaType::getConstList());
	}

	public function testIsValid(): void
	{
		$this->assertTrue(MediaType::isValid('ANIME'));
		$this->assertFalse(MediaType::isValid('foo'));
	}

	public function testInvoke(): void
	{
		$anime = MediaType::ANIME;
		$this->assertEquals('anime', $anime());
	}
}
