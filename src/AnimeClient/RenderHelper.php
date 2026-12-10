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
 * @version     5.3
 * @link        https://git.timshomepage.net/timw4mail/HummingBirdAnimeClient
 */

namespace Aviat\AnimeClient;

use Aura\Html;
use Aviat\AnimeClient\API\Kitsu\Auth;
use Aviat\Ion\ConfigInterface;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A container for helper functions and data for rendering HTML output
 */
class RenderHelper
{
	use ContainerAware;

	/**
	 * The authentication object
	 */
	public Auth $auth;

	/**
	 * The global configuration object
	 */
	public ConfigInterface $config;

	/**
	 * HTML component helper
	 */
	public Html\HelperLocator $component;

	/**
	 * HTML escaper
	 */
	public Html\Escaper $escape;

	/**
	 * HTML render helper
	 */
	public Html\HelperLocator $h;

	/**
	 * Request object
	 */
	protected ServerRequestInterface $request;

	/**
	 * Aura url generator
	 */
	protected \Aura\Router\Generator $url;

	/**
	 * Url generation class
	 */
	private UrlGenerator $urlGenerator;

	/**
	 * Routes that don't require a second navigation level
	 * @var list<string>
	 */
	private static array $formPages = [
		'edit',
		'add',
		'update',
		'update_form',
		'login',
		'logout',
		'details',
		'character',
		'me',
	];

	public function __construct(ContainerInterface $container)
	{
		$this->setContainer($container);

		$this->auth = $container->get('auth');
		$this->component = $container->get('component-helper');
		$this->config = $container->get('config');
		$this->h = $container->get('html-helper');
		$this->escape = $this->h->escape();
		$this->request = $this->container->get('request');
		$this->url = $container->get('aura-router')->getGenerator();
		$this->urlGenerator = $container->get('url-generator');
	}

	/**
	 * Get the base url for css/js/images
	 */
	public function assetUrl(string ...$args): string
	{
		return $this->urlGenerator->assetUrl(...$args);
	}

	/**
	 * Full default path for the list pages
	 */
	public function defaultUrl(string $type): string
	{
		return $this->urlGenerator->defaultUrl($type);
	}

	/**
	 * Retrieve the last url segment
	 */
	public function lastSegment(): string
	{
		return $this->urlGenerator->lastSegment();
	}

	/**
	 * Generate a full url from a path
	 */
	public function urlFromPath(string $path): string
	{
		return $this->urlGenerator->url($path);
	}

	/**
	 * Generate a url from its name and parameters
	 * @param array<string, mixed> $data
	 */
	public function urlFromRoute(string $name, array $data = []): string
	{
		return $this->url->generate($name, $data);
	}

	/**
	 * Is the current user authenticated?
	 */
	public function isAuthenticated(): bool
	{
		return $this->auth->isAuthenticated();
	}

	/**
	 * Escape a value for safe HTML output
	 */
	public function e(mixed $value): string
	{
		return $this->escape->html((string) ($value ?? ''));
	}

	/**
	 * Determine whether to show the sub-menu
	 */
	public function isViewPage(): bool
	{
		$url = $this->request->getUri();
		$pageSegments = explode('/', (string) $url);

		$intersect = array_intersect($pageSegments, self::$formPages);

		return $intersect === [];
	}
}
