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

use Aviat\AnimeClient\Controller\AnimeCollection as AnimeCollectionController;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
final class AnimeCollectionControllerTest extends AnimeClientTestCase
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
		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->index();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testView(): void
	{
		$model = $this->createMock(\Aviat\AnimeClient\Model\AnimeCollection::class);
		$model
			->expects($this->once())
			->method('getCollection')
			->willReturn([]);
		$this->container->setInstance('anime-collection-model', $model);

		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->view();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testForm(): void
	{
		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\AnimeCollection::class);
		$model
			->expects($this->once())
			->method('getMediaTypeList')
			->willReturn([]);
		$this->container->setInstance('anime-collection-model', $model);

		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->form();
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

		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->search();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testAdd(): void
	{
		$this->setSuperGlobals(['_POST' => ['id' => '123', 'media_id' => [1], 'notes' => '']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\AnimeCollection::class);
		$model->expects($this->once())->method('add');
		$model->method('wasAdded')->willReturn(true);
		$this->container->setInstance('anime-collection-model', $model);

		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->add();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testUpdate(): void
	{
		$this->setSuperGlobals(['_POST' => ['hummingbird_id' => '123', 'media_id' => [1]]]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\AnimeCollection::class);
		$model->expects($this->once())->method('update');
		$model->method('wasUpdated')->willReturn(true);
		$this->container->setInstance('anime-collection-model', $model);

		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->edit();
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testDelete(): void
	{
		$this->setSuperGlobals(['_POST' => ['hummingbird_id' => '123']]);

		$auth = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Auth::class);
		$auth->method('isAuthenticated')->willReturn(true);
		$this->container->setInstance('auth', $auth);

		$model = $this->createMock(\Aviat\AnimeClient\Model\AnimeCollection::class);
		$model->expects($this->once())->method('delete');
		$model->method('wasDeleted')->willReturn(true);
		$this->container->setInstance('anime-collection-model', $model);

		$controller = new AnimeCollectionController($this->container);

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

		$model = $this->createMock(\Aviat\AnimeClient\Model\AnimeCollection::class);
		$model
			->expects($this->once())
			->method('get')
			->with('123')
			->willReturn(['id' => '123']);
		$model
			->expects($this->once())
			->method('getMediaTypeList')
			->willReturn([]);
		$this->container->setInstance('anime-collection-model', $model);

		$controller = new AnimeCollectionController($this->container);

		ob_start();
		$controller->form('123');
		ob_end_clean();

		$this->assertTrue(true);
	}
}
