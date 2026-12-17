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

use Aura\Session\Segment;
use Aviat\AnimeClient\API\Kitsu\Auth;
use Aviat\Ion\ConfigInterface;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;
use Aviat\Ion\Event;
use Aviat\Ion\Exception\DoubleRenderException;
use Aviat\Ion\Router\Router;
use Aviat\Ion\Type\EventType;
use Aviat\Ion\View\HtmlView;
use Aviat\Ion\View\HttpView;
use Aviat\Ion\View\JsonView;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\SimpleCache\CacheInterface;

use function Aviat\Ion\_dir;
use function is_array;

/**
 * Controller base, defines output methods
 */
class Controller
{
	use ContainerAware;

	/**
	 * The global configuration object
	 */
	public ConfigInterface $config;

	/**
	 * The authentication object
	 */
	protected Auth $auth;

	/**
	 * Cache manager
	 */
	protected CacheInterface $cache;

	/**
	 * Request object
	 */
	protected ServerRequestInterface $request;

	/**
	 * Url generation class
	 */
	protected UrlGenerator $urlGenerator;

	/**
	 * Router instance for URL generation
	 */
	protected Router $url;

	/**
	 * Session segment
	 */
	protected Segment $session;

	/**
	 * Common data to be sent to views
	 *
	 * @var array<string, mixed>
	 */
	protected array $baseData = [];

	/**
	 * The data bag for rendering
	 */
	protected RenderHelper $renderHelper;

	/**
	 * Controller constructor.
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	public function __construct(ContainerInterface $container)
	{
		$this->setContainer($container);

		$routerUrlGenerator = $container->get('router');
		$session = $container->get('session');
		$urlGenerator = $container->get('url-generator');

		$this->auth = $container->get('auth');
		$this->cache = $container->get('cache');
		$this->config = $container->get('config');
		$this->renderHelper = $container->get('render-helper');
		$this->request = $container->get('request');
		$this->session = $session->getSegment(SESSION_SEGMENT);
		$this->url = $routerUrlGenerator;
		$this->urlGenerator = $urlGenerator;

		$helper = $container->get('html-helper');

		$this->baseData = [
			'_' => $this->renderHelper,
			'auth' => $container->get('auth'),
			'component' => $container->get('component-helper'),
			'container' => $container,
			'config' => $this->config,
			'escape' => $helper->escape(),
			'helper' => $helper,
			'menu_name' => '',
			'message' => $this->session->getFlash('message'), // Get message box data if it exists
			'other_type' => 'manga',
			'url' => $routerUrlGenerator,
			'url_type' => 'anime',
			'urlGenerator' => $urlGenerator,
		];

		// Set up 'global' events
		Event::on(EventType::CLEAR_CACHE, fn () => clearCache($this->cache));
		Event::on(EventType::RESET_CACHE_KEY, fn (string $key) => $this->cache->delete($key));
	}

	/**
	 * Set the current url in the session as the target of a future redirect
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	public function setSessionRedirect(null|string $url = null): void
	{
		$serverParams = $this->request->getServerParams();

		if (! array_key_exists('HTTP_REFERER', $serverParams))
		{
			return;
		}

		$util = $this->container->get('util');
		$referer = (string) $serverParams['HTTP_REFERER'];
		$currentUri = (string) $this->request->getUri();
		$doubleFormPage = $referer === $currentUri;
		$isLoginPage = str_contains($referer, 'login');

		// Don't attempt to set the redirect url if
		// the page is one of the form type pages,
		// and the previous page is also a form type
		if ($doubleFormPage || $isLoginPage)
		{
			return;
		}

		if (null === $url)
		{
			$url = $util->isViewPage()
				? $currentUri
				: $referer;
		}

		if (! $this->isSameOriginUrl($url))
		{
			return;
		}

		$this->session->set('redirect_url', $url);
	}

	/**
	 * Redirect to the url previously set in the session
	 *
	 * If one is not set, redirect to default url
	 *
	 * @throws InvalidArgumentException
	 */
	public function sessionRedirect(): void
	{
		$target = $this->session->get('redirect_url') ?? '/';
		if (! is_string($target) || ! $this->isSameOriginUrl($target))
		{
			$target = '/';
		}

		$this->redirect($target, 303);
		$this->session->set('redirect_url', null);
	}

	/**
	 * Ensure a redirect target is relative or matches the current request host
	 */
	private function isSameOriginUrl(string $url): bool
	{
		if ($url === '' || str_starts_with($url, '//'))
		{
			return false;
		}

		if (str_starts_with($url, '/'))
		{
			return true;
		}

		$targetHost = parse_url($url, PHP_URL_HOST);
		$currentHost = $this->request->getUri()->getHost()
			?: ($this->request->getServerParams()['HTTP_HOST'] ?? '');
		// Strip port from HTTP_HOST if present
		$currentHost = explode(':', (string) $currentHost)[0];

		return is_string($targetHost) && $currentHost !== '' && strcasecmp($targetHost, $currentHost) === 0;
	}

	/**
	 * Check if the current user is authenticated, else halt with 403
	 *
	 * @throws UnauthorizedException
	 */
	protected function checkAuth(): void
	{
		if (! $this->auth->isAuthenticated())
		{
			throw new UnauthorizedException('You must log in to perform this action.', 403);
		}
	}

	/**
	 * Get the string output of a partial template
	 *
	 * @param array<string, mixed> $data
	 */
	protected function loadPartial(HtmlView $view, string $template, array $data = []): string
	{
		$router = $this->container->get('dispatcher');
		$data = array_merge($this->baseData, $data);

		$route = $router->getRoute();
		$data['route_path'] = $route !== null ? $route->path : '';

		$templatePath = _dir($this->config->get('view_path'), "{$template}.php");

		if (! is_file($templatePath))
		{
			throw new InvalidArgumentException("Invalid template : {$template}");
		}

		return $view->renderTemplate($templatePath, $data);
	}

	/**
	 * Render a template with header and footer
	 * @param array<string, mixed> $data
	 */
	protected function renderFullPage(HtmlView $view, string $template, array $data): HtmlView
	{
		$csp = [
			"default-src 'self' media.kitsu.app kitsu-production-media.s3.us-west-002.backblazeb2.com",
			"object-src 'none'",
			"child-src 'self' *.youtube.com",
		];

		$data = array_merge($this->baseData, $data);

		$view->addHeader('Content-Security-Policy', implode('; ', $csp));
		$view->appendOutput($this->loadPartial($view, 'header', $data));

		if (array_key_exists('message', $data) && is_array($data['message']))
		{
			$view->appendOutput($this->loadPartial($view, 'message', $data['message']));
		}

		$view->appendOutput($this->loadPartial($view, $template, $data));
		$view->appendOutput($this->loadPartial($view, 'footer', $data));

		return $view;
	}

	/**
	 * 404 action
	 *
	 * @throws InvalidArgumentException
	 */
	public function notFound(
		string $title = 'Sorry, page not found',
		string $message = 'Page Not Found',
	): never {
		$this->outputHTML(
			'404',
			[
				'title' => $title,
				'message' => $message,
			],
			null,
			404,
		);

		exit();
	}

	/**
	 * Display a generic error page
	 *
	 * @param array<string, string> $headers
	 * @throws InvalidArgumentException
	 */
	public function errorPage(
		int $httpCode,
		string $title,
		string $message,
		string $longMessage = '',
		array $headers = [],
	): void {
		$view = new HtmlView($this->container);
		foreach ($headers as $name => $value)
		{
			$view->addHeader($name, $value);
		}

		$this->outputHTML(
			'error',
			[
				'title' => $title,
				'message' => $message,
				'long_message' => $longMessage,
			],
			$view,
			$httpCode,
		);
	}

	/**
	 * Redirect to the default controller/url from an empty path
	 *
	 * @throws InvalidArgumentException
	 */
	public function redirectToDefaultRoute(): void
	{
		$defaultType = $this->config->get('default_list');
		$this->redirect($this->urlGenerator->defaultUrl($defaultType), 303);
	}

	/**
	 * Set a session flash variable to display a message on
	 * next page load
	 */
	public function setFlashMessage(string $message, string $type = 'info'): void
	{
		static $messages;

		if (! $messages)
		{
			$messages = [];
		}

		$messages[] = [
			'message_type' => $type,
			'message' => $message,
		];

		$this->session->setFlash('message', $messages);
	}

	/**
	 * Helper for consistent page titles
	 *
	 * @param string ...$parts Title segments
	 */
	public function formatTitle(string ...$parts): string
	{
		return implode(' &middot; ', $parts);
	}

	/**
	 * Add a message box to the page
	 *
	 * @throws InvalidArgumentException
	 */
	protected function showMessage(HtmlView $view, string $type, string $message): string
	{
		return $this->loadPartial($view, 'message', [
			'message_type' => $type,
			'message' => $message,
		]);
	}

	/**
	 * Output a template to HTML, using the provided data
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 */
	protected function outputHTML(
		string $template,
		array $data = [],
		null|HtmlView $view = null,
		int $code = 200,
	): void {
		if (null === $view)
		{
			$view = new HtmlView($this->container);
		}

		$view->setStatusCode($code);
		$this->renderFullPage($view, $template, $data)->send();
	}

	/**
	 * Output a JSON Response
	 *
	 * @param int $code - the http status code
	 * @throws DoubleRenderException
	 */
	protected function outputJSON(mixed $data, int $code): void
	{
		JsonView::new()
			->setOutput($data)
			->setStatusCode($code)
			->send();
	}

	/**
	 * Redirect to the selected page
	 */
	protected function redirect(string $url, int $code): void
	{
		HttpView::new()
			->redirect($url, $code)
			->send();
	}
}

// End of BaseController.php
