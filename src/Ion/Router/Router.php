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

namespace Aviat\Ion\Router;

use Aviat\Ion\Attribute\Controller as ControllerAttribute;
use Aviat\Ion\Attribute\DefaultController as DefaultControllerAttribute;
use Aviat\Ion\Attribute\Route as RouteAttribute;
use Aviat\Ion\Router\Exception\RouteNotFoundException;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

/**
 * Attribute-based HTTP router and URL path generator
 */
final class Router
{
	/**
	 * @var array<string, Route>
	 */
	private array $routes = [];

	/**
	 * @var list<Route>|null
	 */
	private null|array $sortedRoutes = null;

	private null|FailureReason $failedReason = null;

	/**
	 * Register a single route definition
	 *
	 * @throws LogicException When a route name is already registered
	 */
	public function addRoute(Route $route): void
	{
		if (array_key_exists($route->name, $this->routes))
		{
			throw new LogicException("Duplicate route name '{$route->name}'");
		}

		$this->routes[$route->name] = $route;
		$this->sortedRoutes = null;
	}

	/**
	 * Discover and register all #[Route] attributes from a controller class
	 *
	 * @param class-string $controllerClass
	 */
	public function registerController(string $controllerClass): void
	{
		$reflection = new ReflectionClass($controllerClass);
		if ($reflection->isAbstract())
		{
			return;
		}

		$isController = $reflection->getAttributes(ControllerAttribute::class, ReflectionAttribute::IS_INSTANCEOF) !== []
			|| $reflection->getAttributes(DefaultControllerAttribute::class, ReflectionAttribute::IS_INSTANCEOF) !== [];

		if (! $isController)
		{
			return;
		}

		foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method)
		{
			$attributes = $method->getAttributes(RouteAttribute::class, ReflectionAttribute::IS_INSTANCEOF);
			foreach ($attributes as $attribute)
			{
				/** @var RouteAttribute $routeAttr */
				$routeAttr = $attribute->newInstance();
				$this->addRoute(new Route(
					name: $routeAttr->name,
					path: $routeAttr->path,
					verb: $routeAttr->verb,
					controller: $controllerClass,
					action: $method->getName(),
					tokens: $routeAttr->tokens,
				));
			}
		}
	}

	/**
	 * Register multiple controller classes
	 *
	 * @param iterable<class-string> $controllerClasses
	 */
	public function registerControllers(iterable $controllerClasses): void
	{
		foreach ($controllerClasses as $controllerClass)
		{
			$this->registerController($controllerClass);
		}
	}

	/**
	 * Discover and register controller classes from a directory and namespace
	 */
	public function registerControllerDirectory(string $directory, string $namespace): void
	{
		$realDir = realpath($directory);
		if ($realDir === false)
		{
			return;
		}

		$files = glob("{$realDir}/*.php");
		if ($files === false)
		{
			return;
		}

		sort($files);
		$baseNamespace = trim($namespace, '\\');

		foreach ($files as $file)
		{
			$className = $baseNamespace . '\\' . basename($file, '.php');
			if (class_exists($className))
			{
				$this->registerController($className);
			}
		}
	}

	/**
	 * Match an incoming PSR-7 request against registered routes
	 */
	public function match(ServerRequestInterface $request): null|MatchedRoute
	{
		$this->failedReason = null;

		$rawPath = $request->getUri()->getPath();
		$trimmed = trim($rawPath, '/');
		$path = $trimmed === '' ? '/' : "/{$trimmed}";
		$method = $request->getMethod();

		$pathMatched = false;

		foreach ($this->getSortedRoutes() as $route)
		{
			$params = $route->matchPath($path);
			if ($params === null)
			{
				continue;
			}

			$pathMatched = true;
			if (! $route->matchesVerb($method))
			{
				continue;
			}

			return new MatchedRoute(
				name: $route->name,
				path: $route->path,
				controller: $route->controller,
				action: $route->action,
				params: $params,
			);
		}

		$this->failedReason = $pathMatched
			? FailureReason::METHOD_NOT_ALLOWED
			: FailureReason::NOT_FOUND;

		return null;
	}

	/**
	 * Get the reason the most recent match() call failed, if any
	 */
	public function getFailedReason(): null|FailureReason
	{
		return $this->failedReason;
	}

	/**
	 * Generate a URL path from a named route and parameters
	 *
	 * @param array<string, int|string> $data
	 * @throws RouteNotFoundException
	 */
	public function generate(string $name, array $data = []): string
	{
		if (! array_key_exists($name, $this->routes))
		{
			throw new RouteNotFoundException("Route '{$name}' not found");
		}

		return $this->routes[$name]->generate($data);
	}

	/**
	 * Return all registered routes keyed by route name
	 *
	 * @return array<string, Route>
	 */
	public function getRoutes(): array
	{
		return $this->routes;
	}

	/**
	 * Clear all registered routes
	 */
	public function clear(): void
	{
		$this->routes = [];
		$this->sortedRoutes = null;
		$this->failedReason = null;
	}

	/**
	 * @return list<Route>
	 */
	private function getSortedRoutes(): array
	{
		if ($this->sortedRoutes === null)
		{
			$routes = array_values($this->routes);
			usort($routes, static fn (Route $a, Route $b): int => $a->compareSpecificity($b));
			$this->sortedRoutes = $routes;
		}

		return $this->sortedRoutes;
	}
}
