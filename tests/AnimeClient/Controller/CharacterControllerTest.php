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

use Aviat\AnimeClient\Controller\Character as CharacterController;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

class MockCharacterController extends CharacterController
{
	public function notFound(
		string $title = 'Sorry, page not found',
		string $message = 'Page Not Found',
	): never {
		throw new \RuntimeException('Bypass exit');
	}
}

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
final class CharacterControllerTest extends AnimeClientTestCase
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
		$model = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Model::class);
		$model
			->expects($this->once())
			->method('getCharacter')
			->with('test-slug')
			->willReturn(['data' => ['findCharacterBySlug' => [
				'id' => '1',
				'slug' => 'test-slug',
				'names' => [
					'canonical' => 'Test',
					'localized' => [],
					'alternatives' => [],
				],
				'image' => ['original' => ['url' => 'test.jpg']],
				'description' => ['en' => 'Test'],
				'media' => ['nodes' => []],
			]]]);
		$this->container->setInstance('kitsu-model', $model);

		$controller = new CharacterController($this->container);

		ob_start();
		$controller->index('test-slug');
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testIndexNotFound(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Model::class);
		$model
			->expects($this->once())
			->method('getCharacter')
			->with('missing-slug')
			->willReturn(['data' => ['findCharacterBySlug' => null]]);
		$this->container->setInstance('kitsu-model', $model);

		$controller = new MockCharacterController($this->container);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Bypass exit');

		$controller->index('missing-slug');
	}
}
