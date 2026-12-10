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

namespace Aviat\AnimeClient\Tests;

use Aviat\AnimeClient\API\FailedResponseException;
use Aviat\AnimeClient\Controller;
use Aviat\AnimeClient\Dispatcher;
use Aviat\AnimeClient\UnauthorizedException;
use Aviat\AnimeClient\UrlGenerator;
use Aviat\Ion\Config;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Friend;
use Aviat\Ion\Router\FailureReason;
use Aviat\Ion\Router\MatchedRoute;
use Aviat\Ion\Router\Route;
use Aviat\Ion\Router\Router;
use InvalidArgumentException;
use JetBrains\PhpStorm\ArrayShape;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
final class DispatcherTest extends AnimeClientTestCase
{
	protected ContainerInterface $container;

	protected Dispatcher $router;

	protected Config $config;

	protected UrlGenerator $urlGenerator;

	protected function doSetUp(array $config, string $uri, string $host, string $method = 'GET'): void
	{
		$GLOBALS['_SERVER'] = array_merge($GLOBALS['_SERVER'], [
			'REQUEST_METHOD' => $method,
			'REQUEST_URI' => $uri,
			'PATH_INFO' => $uri,
			'HTTP_HOST' => $host,
			'SERVER_NAME' => $host,
		]);

		$this->setSuperGlobals([
			'_SERVER' => $GLOBALS['_SERVER'],
		]);

		$logger = new Logger('test_logger');
		$logger->pushHandler(new TestHandler(Logger::DEBUG));

		$this->container->setLogger($logger, 'default');

		if (! empty($config))
		{
			if (! array_key_exists('cache', $config))
			{
				$config['cache'] = [
					'driver' => 'null',
				];
			}

			if (! array_key_exists('asset_path', $config))
			{
				$config['asset_path'] = '/assets';
			}

			if (! array_key_exists('default_list', $config))
			{
				$config['default_list'] = 'anime';
			}

			if (! array_key_exists('default_anime_list_path', $config))
			{
				$config['default_anime_list_path'] = 'watching';
			}

			if (! array_key_exists('root', $config))
			{
				$config['root'] = self::ROOT_DIR;
			}

			if (! array_key_exists('view_path', $config))
			{
				$config['view_path'] = self::TEST_VIEW_DIR;
			}

			$config = new Config($config);
			$this->container->setInstance('config', $config);
		}

		$this->router = new Dispatcher($this->container);
		$this->config = $this->container->get('config');
		$this->urlGenerator = new UrlGenerator($this->container);
		$this->container->setInstance('url-generator', $this->urlGenerator);
	}

	public function testRouterSanity(): void
	{
		$this->doSetUp([], '/', 'localhost');
		$this->assertIsObject($this->router);
	}

	public static function dataRoute(): array
	{
		return [
			'anime_default_routing_manga' => [
				'config' => ['default_list' => 'anime'],
				'controller' => 'manga',
				'host' => 'localhost',
				'uri' => '/manga/plan_to_read',
			],
			'manga_default_routing_anime' => [
				'config' => ['default_list' => 'manga'],
				'controller' => 'anime',
				'host' => 'localhost',
				'uri' => '/anime/watching',
			],
			'anime_default_routing_anime' => [
				'config' => ['default_list' => 'anime'],
				'controller' => 'anime',
				'host' => 'localhost',
				'uri' => '/anime/watching',
			],
			'manga_default_routing_manga' => [
				'config' => ['default_list' => 'manga'],
				'controller' => 'manga',
				'host' => 'localhost',
				'uri' => '/manga/plan_to_read',
			],
		];
	}

	#[DataProvider('dataRoute')]
	public function testRoute(array $config, string $controller, string $host, string $uri): void
	{
		$this->doSetUp($config, $uri, $host);

		$request = $this->container->get('request');

		$this->assertIsArray($this->router->getOutputRoutes());
		$this->assertSame($uri, $request->getServerParams()['REQUEST_URI']);
		$this->assertSame($host, $request->getServerParams()['HTTP_HOST']);
		$this->assertSame($controller, $this->router->getController(), 'Incorrect Route type');

		$route = $this->router->getRoute();
		$this->assertInstanceOf(MatchedRoute::class, $route, 'Route is invalid, not matched');
	}

	public function testDefaultRoute(): void
	{
		$config = [
			'default_anime_list_path' => 'watching',
			'default_manga_list_path' => 'all',
			'default_list' => 'manga',
		];

		$this->expectException(InvalidArgumentException::class);

		$this->doSetUp($config, '/', 'localhost');
		$this->assertSame(
			'https://localhost/manga/all',
			$this->urlGenerator->defaultUrl('manga'),
			'Incorrect default url',
		);
		$this->assertSame(
			'https://localhost/anime/watching',
			$this->urlGenerator->defaultUrl('anime'),
			'Incorrect default url',
		);

		$this->urlGenerator->defaultUrl('foo');
	}

	#[ArrayShape(['controller_list_sanity_check' => 'array'])]
	public static function dataGetControllerList(): array
	{
		$expectedList = [
			'anime' => Controller\Anime::class,
			'anime-collection' => Controller\AnimeCollection::class,
			'character' => Controller\Character::class,
			'misc' => Controller\Misc::class,
			'manga' => Controller\Manga::class,
			'people' => Controller\People::class,
			'settings' => Controller\Settings::class,
			'user' => Controller\User::class,
			'images' => Controller\Images::class,
			'history' => Controller\History::class,
		];

		return [
			'controller_list_sanity_check' => [
				'config' => [
					'default_anime_list_path' => 'watching',
					'default_manga_list_path' => 'all',
					'default_list' => 'manga',
				],
				'expected' => $expectedList,
			],
		];
	}

	#[DataProvider('dataGetControllerList')]
	public function testGetControllerList(array $config, array $expected): void
	{
		$this->doSetUp($config, '/', 'localhost');
		$this->assertEquals($expected, $this->router->getControllerList());
	}

	public function testInvokeNoRoute(): void
	{
		$config = [
			'default_list' => 'anime',
			'default_anime_list_path' => 'watching',
		];
		$this->doSetUp($config, '/not-found', 'localhost');

		$mockController = new MockInvokeController($this->container);
		$this->container->setSimple(
			Controller\Misc::class,
			Controller\Misc::class,
		);
		$this->container->setInstance(Controller\Misc::class, $mockController);
		$this->container->setSimple('misc', Controller\Misc::class);
		$this->container->setInstance('misc', $mockController);

		MockInvokeController::$notFoundCalled = false;

		ob_start();
		$this->router->__invoke();
		ob_end_clean();

		$this->assertTrue(MockInvokeController::$notFoundCalled);
	}

	public function testGetErrorParamsNotFound(): void
	{
		$config = [
			'default_list' => 'anime',
		];
		$this->doSetUp($config, '/not-found', 'localhost');

		$this->assertNull($this->router->getRoute());

		$friend = new Friend($this->router);
		$errorParams = $friend->getErrorParams();

		$this->assertEquals(\Aviat\AnimeClient\NOT_FOUND_METHOD, $errorParams['action_method']);
	}

	public function testCallNotFound(): void
	{
		$this->doSetUp([], '/not-found', 'localhost');
		$friend = new Friend($this->router);

		$model = $this->createMock(\Aviat\AnimeClient\API\Kitsu\Model::class);
		$this->container->setInstance('kitsu-model', $model);

		MockInvokeController::$notFoundCalled = false;

		ob_start();
		$friend->call(MockInvokeController::class, 'notFound', []);
		ob_end_clean();

		$this->assertTrue(MockInvokeController::$notFoundCalled);
	}

	public function testGetRoute(): void
	{
		$this->doSetUp([], '/anime/watching', 'localhost');
		$route = $this->router->getRoute();
		$this->assertInstanceOf(MatchedRoute::class, $route);
		$this->assertSame('anime.list', $route->name);
		$this->assertSame(['status' => 'watching'], $route->params);
	}

	public function testCallFailedResponseException(): void
	{
		$this->doSetUp([], '/', 'localhost');

		$friend = new Friend($this->router);
		$friend->container = $this->container;

		$this->container->setSimple(
			MockErrorController::class,
			MockErrorController::class,
		);

		ob_start();
		$friend->call(MockErrorController::class, 'throwError', []);
		ob_get_clean();

		$this->assertTrue(true);
	}

	public function testGetErrorParams405(): void
	{
		$this->doSetUp([], '/login', 'localhost', 'DELETE');

		$this->assertNull($this->router->getRoute());

		$friend = new Friend($this->router);
		$errorParams = $friend->getErrorParams();
		$this->assertEquals(405, $errorParams['params']['http_code']);
		$this->assertEquals('errorPage', $errorParams['action_method']);
	}

	public function testGetOutputRoutes(): void
	{
		$this->doSetUp([], '/anime/watching', 'localhost');
		$routes = $this->router->getOutputRoutes();
		$this->assertNotEmpty($routes);
		$this->assertArrayHasKey('anime.list', $routes);
		$this->assertArrayHasKey('login', $routes);
	}

	public function testGetControllerAnime(): void
	{
		$this->doSetUp(['default_list' => 'anime'], '/anime/watching', 'localhost');
		$this->assertEquals('anime', $this->router->getController());
	}

	public function testGetControllerManga(): void
	{
		$this->doSetUp(['default_list' => 'manga'], '/manga/reading', 'localhost');
		$this->assertEquals('manga', $this->router->getController());
	}

	public function testGetControllerDefault(): void
	{
		$this->doSetUp(['default_list' => 'anime'], '/', 'localhost');
		$this->assertEquals('anime', $this->router->getController());
	}

	public function testRouteMatchingWithTokens(): void
	{
		$this->doSetUp([], '/test/123', 'localhost');

		$router = new Router();
		$router->addRoute(new Route(
			name: 'test',
			path: '/test/{id}',
			verb: 'get',
			controller: Controller\Anime::class,
			action: 'details',
			tokens: ['id' => '[0-9]+'],
		));
		$this->container->setInstance('router', $router);
		$this->router = new Dispatcher($this->container);

		$route = $this->router->getRoute();
		$this->assertInstanceOf(MatchedRoute::class, $route);
		$this->assertSame('123', $route->params['id']);
		$this->assertSame(Controller\Anime::class, $route->controller);
		$this->assertSame('details', $route->action);
	}

	public function testCallUnauthorizedException(): void
	{
		$this->doSetUp([], '/', 'localhost');

		$friend = new Friend($this->router);
		$friend->container = $this->container;

		$defaultController = $this->createMock(Controller\Misc::class);
		$defaultController
			->expects($this->once())
			->method('errorPage')
			->with(403, 'Forbidden', $this->stringContains('log in'));

		$this->container->set(\Aviat\AnimeClient\DEFAULT_CONTROLLER, static fn () => $defaultController);
		$this->container->setSimple(
			MockErrorController::class,
			MockErrorController::class,
		);

		$friend->call(MockErrorController::class, 'throwUnauthorized', []);
	}
}

/**
 * Mock controller for testing FailedResponseException
 */
class MockErrorController extends Controller\Misc
{
	public function throwError(): void
	{
		throw new FailedResponseException();
	}

	public function throwUnauthorized(): void
	{
		throw new UnauthorizedException('Forbidden', 403);
	}

	public function notFound(
		string $title = 'Sorry, page not found',
		string $message = 'Page Not Found',
	): never {
		throw new \RuntimeException('Bypass exit');
	}
}

class MockInvokeController extends Controller\Misc
{
	public bool $redirected = false;

	public static bool $notFoundCalled = false;

	#[\Override]
	public function redirectToDefaultRoute(): void
	{
		$this->redirected = true;
	}

	#[\Override]
	public function notFound(
		string $title = 'Sorry, page not found',
		string $message = 'Page Not Found',
	): never {
		self::$notFoundCalled = true;
		throw new \RuntimeException('Bypass exit');
	}
}
