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

namespace Aviat\AnimeClient;

use Aviat\AnimeClient\API\FailedResponseException;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Json;
use Aviat\Ion\Router\FailureReason;
use Aviat\Ion\Router\MatchedRoute;
use Aviat\Ion\Router\Route;
use Aviat\Ion\Router\Router;
use Aviat\Ion\Type\StringType;
use ReflectionClass;
use ReflectionException;
use Throwable;

use function Aviat\Ion\_dir;

/**
 * Basic routing / dispatch
 */
final class Dispatcher extends RoutingBase
{
	/**
	 * The attribute-based router
	 */
	protected Router $router;

	/**
	 * Constructor
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);
		$this->router = $this->container->get('router');
	}

	/**
	 * Handle the current route
	 *
	 * @throws ReflectionException
	 */
	public function __invoke(null|MatchedRoute $route = null): void
	{
		$logger = $this->container->getLogger();

		if ($route === null)
		{
			$route = $this->getRoute();

			$logger?->info('Dispatcher - Route invoke arguments');
			$logger?->info(print_r($route, true));
		}

		if ($this->isRateLimited($route))
		{
			return;
		}

		if ($route === null)
		{
			$errorRoute = $this->getErrorParams();
			$this->call(DEFAULT_CONTROLLER, $errorRoute['action_method'], $errorRoute['params']);

			return;
		}

		$logger?->info(Json::encode($route->params));

		$this->call($route->controller, $route->action, $route->params);
	}

	/**
	 * Track the request IP and enforce configured rate limits.
	 */
	private function isRateLimited(null|MatchedRoute $route): bool
	{
		$rateLimitConfig = (array) ($this->config->get('rate_limit') ?? []);
		if (! ($rateLimitConfig['enabled'] ?? false))
		{
			return false;
		}

		if (
			! $this->container->has('ip-resolver')
			|| ! $this->container->has('ip-tracker')
			|| ! $this->container->has('rate-limiter')
		) {
			return false;
		}

		/** @var Security\ClientIpResolver $ipResolver */
		$ipResolver = $this->container->get('ip-resolver');
		/** @var Security\IpTracker $ipTracker */
		$ipTracker = $this->container->get('ip-tracker');
		/** @var Security\RateLimiter $rateLimiter */
		$rateLimiter = $this->container->get('rate-limiter');

		$ip = $ipResolver->resolve($this->request);
		$path = $this->request->getUri()->getPath();
		$userAgent = $this->request->getHeaderLine('User-Agent');
		$result = $rateLimiter->check($ip, $route?->name);

		$ipTracker->recordHit($ip, $path, $userAgent, ! $result->allowed);

		if ($result->allowed)
		{
			return false;
		}

		if ($result->blocked)
		{
			$this->container->getLogger()?->warning('Blocked IP access attempt', [
				'ip' => $ip,
				'path' => $path,
				'route' => $route?->name,
			]);

			$this->getDefaultController()->errorPage(
				403,
				'Forbidden',
				'Access denied.',
			);

			return true;
		}

		$this->container->getLogger()?->warning('Rate limit exceeded', [
			'ip' => $ip,
			'path' => $path,
			'route' => $route?->name,
			'bucket' => $result->bucket,
			'retry_after' => $result->retryAfter,
		]);

		$this->getDefaultController()->errorPage(
			429,
			'Too Many Requests',
			'Rate limit exceeded. Please try again later.',
			headers: [
				'Retry-After' => (string) $result->retryAfter,
				'X-RateLimit-Limit' => (string) $result->limit,
				'X-RateLimit-Remaining' => (string) $result->remaining,
				'X-RateLimit-Reset' => (string) $result->resetAt,
			],
		);

		return true;
	}

	/**
	 * Get the current matched route object, if one matches
	 */
	public function getRoute(): null|MatchedRoute
	{
		$logger = $this->container->getLogger();

		$rawRoute = $this->request->getUri()->getPath();
		$routePath = '/' . trim($rawRoute, '/');

		if ($logger !== null)
		{
			$logger->info('Dispatcher - Routing data from get_route method');
			$logger->info(print_r([
				'route_path' => $routePath,
			], true));
		}

		return $this->router->match($this->request);
	}

	/**
	 * Get list of registered routes
	 *
	 * @return array<string, Route>
	 */
	public function getOutputRoutes(): array
	{
		return $this->router->getRoutes();
	}

	/**
	 * Get the type of route, to select the current controller
	 */
	public function getController(): string
	{
		$routeType = $this->config->get('default_list');
		$requestUri = $this->request->getUri()->getPath();
		$path = trim($requestUri, '/');

		$segments = explode('/', $path);
		$controller = reset($segments);

		$logger = $this->container->getLogger();
		$logger?->info('Controller: ' . $controller);

		if ($controller === '')
		{
			return (string) $routeType;
		}

		return $controller;
	}

	/**
	 * Get the list of controllers in the default namespace
	 *
	 * @return array<string, string>
	 */
	public function getControllerList(): array
	{
		$defaultNamespace = DEFAULT_CONTROLLER_NAMESPACE;
		$find = ['\\', 'Aviat/AnimeClient/'];
		$replace = ['/', ''];

		$path = str_replace($find, $replace, $defaultNamespace);
		$path = trim($path, '/');

		$actualPath = realpath(_dir(SRC_DIR, $path));
		$classFiles = glob("{$actualPath}/*.php");
		if ($classFiles === false)
		{
			return [];
		}

		$controllers = [];

		foreach ($classFiles as $file)
		{
			$rawClassName = basename(str_replace('.php', '', $file));
			$path = (string) StringType::from($rawClassName)->dasherize();
			$className = trim($defaultNamespace . '\\' . $rawClassName, '\\');

			if (class_exists($className) && new ReflectionClass($className)->isAbstract())
			{
				continue;
			}

			$controllers[$path] = $className;
		}

		return $controllers;
	}

	/**
	 * Create the controller object and call the appropriate method
	 *
	 * @param string $controllerName - The full namespace of the controller class
	 * @param array<mixed> $params
	 */
	protected function call(string $controllerName, string $method, array $params): void
	{
		$logger = $this->container->getLogger();

		try
		{
			$map = $this->getControllerList();
			$containerKey = array_search($controllerName, $map, true) ?: $controllerName;

			$controller = $this->container->has($containerKey)
				? $this->container->get($containerKey)
				: ($this->container->has($controllerName)
					? $this->container->get($controllerName)
					: new $controllerName($this->container));

			if (! method_exists($controller, $method))
			{
				$logger?->warning('Dispatcher - controller method not found', [
					'controller' => $controllerName,
					'method' => $method,
				]);
				$controller->errorPage(404, 'Not Found', 'The requested page could not be found.');

				return;
			}

			// Run the appropriate controller method
			$logger?->debug('Dispatcher - controller arguments', $params);

			$params = array_values($params);
			$controller->{$method}(...$params);
		}
		catch (UnauthorizedException)
		{
			$this->getDefaultController()->errorPage(
				403,
				'Forbidden',
				'You must <a href="/login">log in</a> to perform this action.',
			);
		}
		catch (FailedResponseException $e)
		{
			$logger?->error('API request failed', [
				'exception' => $e->getMessage(),
				'code' => $e->getCode(),
			]);

			$this->getDefaultController()->errorPage(
				500,
				'API request timed out',
				'Failed to retrieve data from API (╯°□°)╯︵ ┻━┻',
			);
		}
		catch (Throwable $e)
		{
			$logger?->error('Unhandled exception in controller dispatch', [
				'controller' => $controllerName,
				'method' => $method,
				'exception' => $e->getMessage(),
				'trace' => $e->getTraceAsString(),
			]);

			$this->getDefaultController()->errorPage(
				500,
				'Internal Server Error',
				'An unexpected error occurred while processing your request.',
			);
		}
	}

	/**
	 * Resolve or instantiate the default controller for rendering error pages
	 */
	private function getDefaultController(): Controller
	{
		$controllerName = DEFAULT_CONTROLLER;

		return $this->container->has($controllerName)
			? $this->container->get($controllerName)
			: new $controllerName($this->container);
	}

	/**
	 * Get the appropriate params for the error page based on the failed route
	 *
	 * @return array<string, mixed>
	 */
	protected function getErrorParams(): array
	{
		$logger = $this->container->getLogger();
		$failure = $this->router->getFailedReason();

		if ($logger !== null)
		{
			$logger->info('Dispatcher - failed route');
			$logger->info(print_r($failure, true));
		}

		$actionMethod = ERROR_MESSAGE_METHOD;
		$params = [];

		switch ($failure)
		{
			case FailureReason::METHOD_NOT_ALLOWED:
				$params = [
					'http_code' => 405,
					'title' => '405 Method Not Allowed',
					'message' => 'Invalid HTTP Verb',
				];
				break;

			default:
				$actionMethod = NOT_FOUND_METHOD;
				break;
		}

		return [
			'params' => $params,
			'action_method' => $actionMethod,
		];
	}
}

// End of Dispatcher.php