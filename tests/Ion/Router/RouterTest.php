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

namespace Aviat\Ion\Tests\Router;

use Aviat\Ion\Attribute\Controller;
use Aviat\Ion\Attribute\DefaultController;
use Aviat\Ion\Attribute\Route as RouteAttribute;
use Aviat\Ion\Router\Exception\RouteNotFoundException;
use Aviat\Ion\Router\FailureReason;
use Aviat\Ion\Router\MatchedRoute;
use Aviat\Ion\Router\Route;
use Aviat\Ion\Router\Router;
use Laminas\Diactoros\ServerRequest;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class RouterTest extends TestCase
{
	public function testRegisterControllerAndMatchStaticAndDynamicRoutes(): void
	{
		$router = new Router();
		$router->registerControllers([
			StubDefaultController::class,
			StubMediaController::class,
			StubPlainClass::class,
		]);

		// Plain class without #[Controller]/#[DefaultController] should be ignored
		$this->assertArrayNotHasKey('ignored.route', $router->getRoutes());

		// Root route
		$rootMatch = $router->match(new ServerRequest([], [], '/', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $rootMatch);
		$this->assertSame('home', $rootMatch->name);
		$this->assertSame(StubDefaultController::class, $rootMatch->controller);
		$this->assertSame('index', $rootMatch->action);
		$this->assertSame([], $rootMatch->params);

		// Static route /media/add must beat parameterized /media/{status}{/view}
		$addMatch = $router->match(new ServerRequest([], [], '/media/add', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $addMatch);
		$this->assertSame('media.add.get', $addMatch->name);
		$this->assertSame('addForm', $addMatch->action);

		// Same path with POST verb must match POST route
		$addPostMatch = $router->match(new ServerRequest([], [], '/media/add', 'POST'));
		$this->assertInstanceOf(MatchedRoute::class, $addPostMatch);
		$this->assertSame('media.add.post', $addPostMatch->name);
		$this->assertSame('add', $addPostMatch->action);

		// Static /media/details/random must beat /media/details/{id}
		$randomMatch = $router->match(new ServerRequest([], [], '/media/details/random', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $randomMatch);
		$this->assertSame('media.random', $randomMatch->name);

		// Dynamic /media/details/{id}
		$detailsMatch = $router->match(new ServerRequest([], [], '/media/details/cowboy-bebop', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $detailsMatch);
		$this->assertSame('media.details', $detailsMatch->name);
		$this->assertSame(['id' => 'cowboy-bebop'], $detailsMatch->params);
	}

	public function testOptionalSegmentMatchingAndPatternPreservation(): void
	{
		$router = new Router();
		$router->registerController(StubMediaController::class);

		$withoutOptional = $router->match(new ServerRequest([], [], '/media/watching', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $withoutOptional);
		$this->assertSame('media.list', $withoutOptional->name);
		$this->assertSame('/media/{status}{/view}', $withoutOptional->path);
		$this->assertSame(['status' => 'watching'], $withoutOptional->params);

		$withOptional = $router->match(new ServerRequest([], [], '/media/watching/list', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $withOptional);
		$this->assertSame(['status' => 'watching', 'view' => 'list'], $withOptional->params);

		// Trailing slash normalization on request
		$trailingSlash = $router->match(new ServerRequest([], [], '/media/watching/', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $trailingSlash);
		$this->assertSame(['status' => 'watching'], $trailingSlash->params);
	}

	public function testTokenConstraintsAndFailureReasons(): void
	{
		$router = new Router();
		$router->registerController(StubMediaController::class);

		// Numeric token matches digits
		$numericMatch = $router->match(new ServerRequest([], [], '/media/item/42', 'GET'));
		$this->assertInstanceOf(MatchedRoute::class, $numericMatch);
		$this->assertSame(['id' => '42'], $numericMatch->params);

		// Non-numeric id fails token constraint -> 404
		$this->assertNull($router->match(new ServerRequest([], [], '/media/item/123-abc', 'GET')));
		$this->assertSame(FailureReason::NOT_FOUND, $router->getFailedReason());

		// Wrong HTTP verb on existing path -> 405
		$this->assertNull($router->match(new ServerRequest([], [], '/media/item/42', 'DELETE')));
		$this->assertSame(FailureReason::METHOD_NOT_ALLOWED, $router->getFailedReason());

		// HEAD matches GET routes
		$headMatch = $router->match(new ServerRequest([], [], '/media/item/42', 'HEAD'));
		$this->assertInstanceOf(MatchedRoute::class, $headMatch);
		$this->assertSame('media.edit', $headMatch->name);
	}

	public function testUrlGenerationAndNotFound(): void
	{
		$router = new Router();
		$router->registerController(StubMediaController::class);

		$this->assertSame('/media/add', $router->generate('media.add.get'));
		$this->assertSame('/media/item/99', $router->generate('media.edit', ['id' => 99]));
		$this->assertSame('/media/watching', $router->generate('media.list', ['status' => 'watching']));
		$this->assertSame(
			'/media/watching/list',
			$router->generate('media.list', ['status' => 'watching', 'view' => 'list']),
		);

		$this->expectException(RouteNotFoundException::class);
		$router->generate('missing.route');
	}

	public function testDuplicateRouteNameThrows(): void
	{
		$router = new Router();
		$router->addRoute(new Route('dup', '/one', 'get', StubDefaultController::class, 'index'));

		$this->expectException(LogicException::class);
		$router->addRoute(new Route('dup', '/two', 'get', StubDefaultController::class, 'index'));
	}

	public function testRegisterControllerDirectoryOnAppControllers(): void
	{
		$router = new Router();
		$router->registerControllerDirectory(
			\Aviat\AnimeClient\SRC_DIR . '/Controller',
			\Aviat\AnimeClient\Controller::class,
		);

		$routes = $router->getRoutes();
		$this->assertArrayHasKey('index_redirect', $routes);
		$this->assertArrayHasKey('anime.list', $routes);
		$this->assertArrayHasKey('anime.add.get', $routes);
		$this->assertArrayHasKey('anime.add.post', $routes);
		$this->assertArrayHasKey('anime.random', $routes);
		$this->assertArrayHasKey('manga.list', $routes);
		$this->assertArrayHasKey('anime.collection.view', $routes);
		$this->assertArrayHasKey('character', $routes);
		$this->assertArrayHasKey('person', $routes);
		$this->assertArrayHasKey('image_proxy', $routes);
		$this->assertArrayHasKey('settings', $routes);
		$this->assertArrayHasKey('user_info', $routes);
		$this->assertArrayHasKey('history', $routes);

		// Verify specificity ordering on real app routes
		$animeRandom = $router->match(new ServerRequest([], [], '/anime/details/random', 'GET'));
		$this->assertSame('anime.random', $animeRandom?->name);

		$animeDetails = $router->match(new ServerRequest([], [], '/anime/details/cowboy-bebop', 'GET'));
		$this->assertSame('anime.details', $animeDetails?->name);

		$animeAdd = $router->match(new ServerRequest([], [], '/anime/add', 'GET'));
		$this->assertSame('anime.add.get', $animeAdd?->name);

		$animeList = $router->match(new ServerRequest([], [], '/anime/watching/list', 'GET'));
		$this->assertSame('anime.list', $animeList?->name);
		$this->assertSame(['status' => 'watching', 'view' => 'list'], $animeList?->params);

		$imageProxy = $router->match(new ServerRequest([], [], '/public/images/anime/1234-original.webp', 'GET'));
		$this->assertSame('image_proxy', $imageProxy?->name);
		$this->assertSame(['type' => 'anime', 'file' => '1234-original.webp'], $imageProxy?->params);
	}
}

#[DefaultController]
final class StubDefaultController
{
	#[RouteAttribute('home', '/')]
	public function index(): void {}
}

#[Controller('media')]
final class StubMediaController
{
	#[RouteAttribute('media.list', '/media/{status}{/view}', tokens: [
		'status' => '[a-z_]+',
		'view' => '[a-z_]+',
	])]
	public function index(): void {}

	#[RouteAttribute('media.add.get', '/media/add')]
	public function addForm(): void {}

	#[RouteAttribute('media.add.post', '/media/add', RouteAttribute::POST)]
	public function add(): void {}

	#[RouteAttribute('media.edit', '/media/item/{id}', tokens: ['id' => '[0-9]+'])]
	public function edit(): void {}

	#[RouteAttribute('media.details', '/media/details/{id}')]
	public function details(): void {}

	#[RouteAttribute('media.random', '/media/details/random')]
	public function random(): void {}
}

final class StubPlainClass
{
	#[RouteAttribute('ignored.route', '/ignored')]
	public function index(): void {}
}
