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

namespace Aviat\AnimeClient\Controller;

use Aviat\AnimeClient\API\Kitsu\Model;
use Aviat\AnimeClient\API\Kitsu\Transformer\CharacterTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\PersonTransformer;
use Aviat\AnimeClient\Controller as BaseController;
use Aviat\Ion\Attribute\DefaultController;
use Aviat\Ion\Attribute\Route;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Event;
use Aviat\Ion\Type\EventType;
use Aviat\Ion\View\HtmlView;

/**
 * Controller for handling routes that don't fit elsewhere
 */
#[DefaultController]
final class Misc extends BaseController
{
	private Model $model;

	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);
		$this->model = $container->get('kitsu-model');
	}

	/**
	 * Redirect to the default controller/url from an empty path
	 */
	#[Route('index_redirect', '/')]
	public function index(): void
	{
		parent::redirectToDefaultRoute();
	}

	/**
	 * Purges the API cache
	 */
	#[Route('cache_purge', '/cache_purge')]
	public function clearCache(): void
	{
		$this->checkAuth();

		Event::emit(EventType::CLEAR_CACHE);

		$this->outputHTML('blank', [
			'title' => 'Cache cleared',
		]);
	}

	/**
	 * Show the login form
	 */
	#[Route('login', '/login')]
	public function login(string $status = ''): void
	{
		$message = '';

		$view = new HtmlView($this->container);

		if ($status !== '')
		{
			$message = $this->showMessage($view, 'error', $status);
		}

		// Set the redirect url
		$this->setSessionRedirect();

		$this->outputHTML(
			'login',
			[
				'title' => 'Api login',
				'message' => $message,
			],
			$view,
		);
	}

	/**
	 * Attempt login authentication
	 */
	#[Route('login.post', '/login', Route::POST)]
	public function loginAction(): void
	{
		$post = (array) $this->request->getParsedBody();
		$password = $post['password'] ?? '';

		if (is_string($password) && $password !== '' && $this->auth->authenticate($password))
		{
			$this->sessionRedirect();

			return;
		}

		$ip = $this->container->has('ip-resolver')
			? $this->container->get('ip-resolver')->resolve($this->request)
			: ($this->request->getServerParams()['REMOTE_ADDR'] ?? '');

		$this->container->getLogger()?->warning('Login attempt failed', [
			'ip' => $ip,
			'reason' => (! is_string($password) || $password === '')
				? 'empty_password'
				: 'authentication_failed',
		]);

		$this->setFlashMessage('Invalid username or password.');
		$this->redirect($this->url->generate('login'), 303);
	}

	/**
	 * Deauthorize the current user
	 */
	#[Route('logout', '/logout')]
	public function logout(): void
	{
		$this->auth->logout();

		$this->redirectToDefaultRoute();
	}

	/**
	 * Check if the current user is logged in
	 */
	#[Route('heartbeat', '/heartbeat')]
	public function heartbeat(): void
	{
		$this->outputJSON(['hasAuth' => $this->auth->isAuthenticated()], 200);
	}

	/**
	 * Show information about a character
	 */
	public function character(string $slug): void
	{
		$rawData = $this->model->getCharacter($slug);

		if (! array_key_exists('data', $rawData) || $rawData['data'] === [])
		{
			$this->notFound(
				$this->formatTitle(
					'Characters',
					'Character not found',
				),
				'Character Not Found',
			);
		}

		$data = new CharacterTransformer()
			->transform($rawData)
			->toArray();

		$this->outputHTML('character/details', [
			'title' => $this->formatTitle(
				'Characters',
				$data['name'],
			),
			'data' => $data,
		]);
	}

	/**
	 * Show information about a person
	 */
	public function person(string $slug): void
	{
		$rawData = $this->model->getPerson($slug);
		$data = new PersonTransformer()
			->transform($rawData)
			->toArray();

		if (! array_key_exists('data', $rawData) || $rawData['data'] === [])
		{
			$this->notFound(
				$this->formatTitle(
					'People',
					'Person not found',
				),
				'Person Not Found',
			);
		}

		$this->outputHTML('person/details', [
			'title' => $this->formatTitle(
				'People',
				$data['name'],
			),
			'data' => $data,
		]);
	}
}
