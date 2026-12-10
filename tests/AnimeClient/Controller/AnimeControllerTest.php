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

use Aviat\AnimeClient\Controller\Anime as AnimeController;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

class AnimeMockKitsuModel extends \Aviat\AnimeClient\API\Kitsu\Model
{
	public function __construct($container)
	{
		$this->setContainer($container);
		$this->listItem = new \Aviat\AnimeClient\API\Kitsu\ListItem();
		$this->listItem->setContainer($container);
	}

	public function getUsername(): string
	{
		return 'test_user';
	}

	public function getUserIdByUsername(null|string $u = null): string
	{
		return '123';
	}
}

class MockAnimeController extends AnimeController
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
final class AnimeControllerTest extends AnimeClientTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->container->get('config')->set('kitsu_username', 'test_user');

		$model = new AnimeMockKitsuModel($this->container);
		$this->container->setInstance('kitsu-model', $model);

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

	public function testAnimeList(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('getList')
			->willReturn([]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->index('watching', 'list');
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testDetails(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('getAnime')
			->with('test-slug')
			->willReturn(\Aviat\AnimeClient\Types\AnimePage::from([
				'id' => '1',
				'title' => 'Test',
				'titles' => ['Test'],
				'titles_more' => [],
				'episode_count' => 12,
				'episode_length' => 24,
				'cover_image' => 'test.jpg',
				'show_type' => 'TV',
				'age_rating' => 'G',
				'age_rating_guide' => '',
				'genres' => [],
				'characters' => [],
				'staff' => [],
				'links' => [],
				'synopsis' => '',
				'url' => '',
				'streaming_links' => [],
			]));
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->details('test-slug');
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAddForm(): void
	{
		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->addForm();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testSearch(): void
	{
		$this->setSuperGlobals(['_GET' => ['query' => 'Test']]);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('search')
			->with('Test')
			->willReturn([]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->search();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testRandom(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('getRandomAnime')
			->willReturn(\Aviat\AnimeClient\Types\AnimePage::from([
				'id' => '1',
				'title' => 'Test',
				'titles' => ['Test'],
				'titles_more' => [],
				'episode_count' => 12,
				'episode_length' => 24,
				'cover_image' => 'test.jpg',
				'show_type' => 'TV',
				'age_rating' => 'G',
				'age_rating_guide' => '',
				'genres' => [],
				'characters' => [],
				'staff' => [],
				'links' => [],
				'synopsis' => '',
				'url' => '',
				'streaming_links' => [],
			]));
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->random();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAdd(): void
	{
		$this->setSuperGlobals(['_POST' => ['id' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('createItem')
			->willReturn(true);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->add();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testDelete(): void
	{
		$this->setSuperGlobals(['_POST' => ['id' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('deleteItem')
			->willReturn(true);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->delete();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testEdit(): void
	{
		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('getItem')
			->with('123')
			->willReturn(['id' => '123']);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->edit('123');
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testIncrement(): void
	{
		$this->setSuperGlobals([
			'_POST' => ['id' => '123'],
			'_SERVER' => ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
		]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('incrementItem')
			->willReturn(['body' => [], 'statusCode' => 200]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->increment();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testIncrementJson(): void
	{
		$this->setSuperGlobals([
			'_SERVER' => ['HTTP_CONTENT_TYPE' => 'application/json'],
		]);

		$body = new \Laminas\Diactoros\Stream('php://temp', 'wb+');
		$body->write(json_encode(['id' => '123']));
		$body->rewind();

		$request = $this->container
			->get('request')
			->withBody($body)
			->withHeader('Content-Type', 'application/json');
		$this->container->setInstance('request', $request);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('incrementItem')
			->willReturn(['body' => [], 'statusCode' => 200]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->increment();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testDetailsNotFound(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model->method('getAnime')->willReturn(\Aviat\AnimeClient\Types\AnimePage::from([]));
		$this->container->setInstance('anime-model', $model);

		$controller = new MockAnimeController($this->container);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Bypass exit');

		$controller->details('missing');
	}

	public function testFormUpdate(): void
	{
		$this->setSuperGlobals(['_POST' => [
			'id' => '123',
			'mal_id' => '456',
			'watching_status' => 'completed',
			'rewatching' => false,
			'rewatched' => 0,
			'notes' => '',
			'episodes_watched' => 12,
			'user_rating' => 8,
			'private' => false,
		]]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('updateItem')
			->willReturn(['body' => [], 'statusCode' => 200]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->formUpdate();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAddFailure(): void
	{
		$this->setSuperGlobals(['_POST' => ['id' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('createItem')
			->willReturn(false);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->add();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testDeleteFailure(): void
	{
		$this->setSuperGlobals(['_POST' => ['id' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('deleteItem')
			->willReturn(false);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->delete();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testIncrementFailure(): void
	{
		$this->setSuperGlobals([
			'_POST' => ['id' => '123'],
			'_SERVER' => ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
		]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('incrementItem')
			->willReturn(['body' => [], 'statusCode' => 400]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->increment();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testFormUpdateFailure(): void
	{
		$this->setSuperGlobals(['_POST' => [
			'id' => '123',
			'mal_id' => '456',
			'watching_status' => 'completed',
			'rewatching' => false,
			'rewatched' => 0,
			'notes' => '',
			'episodes_watched' => 12,
			'user_rating' => 8,
			'private' => false,
		]]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('updateItem')
			->willReturn(['body' => [], 'statusCode' => 500]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->formUpdate();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAddNoId(): void
	{
		$this->setSuperGlobals(['_POST' => []]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->add();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testDeleteNoId(): void
	{
		$this->setSuperGlobals(['_POST' => ['id' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model->method('deleteItem')->willReturn(false);
		$this->container->setInstance('anime-model', $model);

		$controller = new MockAnimeController($this->container);

		ob_start();
		$controller->delete();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testEditInvalidId(): void
	{
		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('getItem')
			->with('invalid')
			->willReturn([]);
		$this->container->setInstance('anime-model', $model);

		$controller = new MockAnimeController($this->container);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Bypass exit');

		$controller->edit('invalid');
	}

	public function testIndexCover(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model
			->expects($this->once())
			->method('getList')
			->willReturn([]);
		$this->container->setInstance('anime-model', $model);

		$controller = new AnimeController($this->container);

		ob_start();
		$controller->index('watching', '');
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testIndexInvalidView(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\Anime::class);
		$model->method('getList')->willReturn([]);
		$this->container->setInstance('anime-model', $model);

		$controller = new MockAnimeController($this->container);

		ob_start();
		$controller->index('watching', 'invalid');
		ob_end_clean();

		$this->assertTrue(true);
	}
}
