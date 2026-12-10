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

use Aviat\AnimeClient\Enum\SyncAction;
use PHPUnit\Framework\TestCase;

final class SyncActionTest extends TestCase
{
	public function testEnumValues(): void
	{
		$this->assertEquals('create', SyncAction::CREATE->value);
		$this->assertEquals('update', SyncAction::UPDATE->value);
		$this->assertEquals('delete', SyncAction::DELETE->value);
	}

	public function testGetConstList(): void
	{
		$expected = ['CREATE', 'UPDATE', 'DELETE'];
		$this->assertEquals($expected, SyncAction::getConstList());
	}
}
