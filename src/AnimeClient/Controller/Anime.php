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

use Aviat\AnimeClient\API\Enum\AnimeWatchingStatus\Kitsu as KitsuWatchingStatus;
use Aviat\AnimeClient\API\Kitsu\Transformer\AnimeListTransformer;
use Aviat\AnimeClient\API\Mapping\AnimeWatchingStatus;
use Aviat\AnimeClient\Model\Anime as AnimeModel;
use Aviat\Ion\Attribute\Controller;
use Aviat\Ion\Attribute\Route;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;
use Aviat\Ion\Router\Exception\RouteNotFoundException;
use InvalidArgumentException;
use Throwable;

use const Aviat\AnimeClient\ALPHA_SLUG_PATTERN;
use const Aviat\AnimeClient\SLUG_PATTERN;

/**
 * Controller for Anime-related pages
 */
#[Controller('anime')]
final class Anime extends AbstractMediaController
{
	/**
	 * The anime list model
	 */
	protected AnimeModel $model;

	/**
	 * Constructor
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);

		$this->model = $container->get('anime-model');

		$this->baseData = array_merge($this->baseData, [
			'menu_name' => 'anime_list',
			'other_type' => 'manga',
			'url_type' => 'anime',
		]);
	}

	#[\Override]
	protected function mediaType(): string
	{
		return 'anime';
	}

	#[\Override]
	protected function mediaModel(): AnimeModel
	{
		return $this->model;
	}

	/**
	 * Show a portion, or all of the anime list
	 *
	 * @param string $status - The section of the list
	 * @param string|null $view - List or cover view
	 * @throws InvalidArgumentException
	 * @throws Throwable
	 */
	#[Route('anime.list', '/anime/{status}{/view}', tokens: [
		'status' => ALPHA_SLUG_PATTERN,
		'view' => ALPHA_SLUG_PATTERN,
	])]
	public function index(
		string $status = KitsuWatchingStatus::WATCHING,
		null|string $view = null,
	): void {
		if (! in_array(
			$status,
			[
				'all',
				'watching',
				'plan_to_watch',
				'on_hold',
				'dropped',
				'completed',
			],
			true,
		))
		{
			$this->errorPage(404, 'Not Found', 'Page not found');

			return;
		}

		$title = array_key_exists($status, AnimeWatchingStatus::ROUTE_TO_TITLE)
			? $this->formatTitle(
				$this->config->get('whose_list') . "'s Anime List",
				AnimeWatchingStatus::ROUTE_TO_TITLE[$status],
			)
			: '';

		$viewMap = [
			'' => 'cover',
			'list' => 'list',
		];

		$data = $status !== 'all'
			? $this->model->getList(AnimeWatchingStatus::ROUTE_TO_KITSU[$status])
			: $this->model->getAllLists();

		$this->outputHTML('anime/' . ($viewMap[$view ?? ''] ?? 'cover'), [
			'title' => $title,
			'sections' => $data,
		]);
	}

	/**
	 * Form to add an anime
	 *
	 * @throws ContainerException
	 * @throws InvalidArgumentException
	 * @throws NotFoundException
	 * @throws RouteNotFoundException
	 * @throws Throwable
	 */
	#[Route('anime.add.get', '/anime/add')]
	public function addForm(): void
	{
		$this->checkAuth();

		$this->setSessionRedirect();
		$this->outputHTML('anime/add', [
			'title' => $this->formatTitle(
				$this->config->get('whose_list') . "'s Anime List",
				'Add',
			),
			'action_url' => $this->url->generate('anime.add.post'),
			'status_list' => AnimeWatchingStatus::KITSU_TO_TITLE,
		]);
	}

	/**
	 * Add an anime to the list
	 *
	 * @throws Throwable
	 */
	#[Route('anime.add.post', '/anime/add', Route::POST)]
	public function add(): void
	{
		$this->handleAdd();
	}

	/**
	 * Form to edit details about a series
	 */
	#[Route('anime.edit', '/anime/edit/{id}/{status}', tokens: [
		'id' => SLUG_PATTERN,
		'status' => SLUG_PATTERN,
	])]
	public function edit(string $id, string $_status = 'all'): void
	{
		$this->checkAuth();

		$item = $this->model->getItem($id);

		if ($item === [])
		{
			$this->notFound(
				$this->formatTitle(
					$this->config->get('whose_list') . "'s Anime List",
					'Edit',
					'Series not found',
				),
				'Series Not Found',
			);
		}

		$this->setSessionRedirect();

		$this->outputHTML('anime/edit', [
			'title' => $this->formatTitle(
				$this->config->get('whose_list') . "'s Anime List",
				'Edit',
			),
			'item' => $item,
			'statuses' => AnimeWatchingStatus::KITSU_TO_TITLE,
			'action' => $this->url->generate('anime.update.post'),
		]);
	}

	/**
	 * Search for anime
	 */
	#[Route('anime.search', '/anime/search')]
	public function search(): void
	{
		$this->handleSearch();
	}

	/**
	 * Update an anime item via a form submission
	 *
	 * @throws Throwable
	 */
	#[Route('anime.update.post', '/anime/update_form', Route::POST)]
	public function formUpdate(): void
	{
		$this->handleFormUpdate(new AnimeListTransformer());
	}

	/**
	 * Increase the watched count for an anime item
	 *
	 * @throws Throwable
	 */
	#[Route('anime.increment', '/anime/increment', Route::POST)]
	public function increment(): void
	{
		$this->handleIncrement();
	}

	/**
	 * Remove an anime from the list
	 *
	 * @throws Throwable
	 */
	#[Route('anime.delete', '/anime/delete', Route::POST)]
	public function delete(): void
	{
		$this->handleDelete();
	}

	/**
	 * View details of an anime
	 *
	 * @throws InvalidArgumentException
	 */
	#[Route('anime.details', '/anime/details/{id}', tokens: [
		'id' => SLUG_PATTERN,
	])]
	public function details(string $id): void
	{
		$this->renderDetails(fn () => $this->model->getAnime($id));
	}

	#[Route('anime.random', '/anime/details/random')]
	public function random(): void
	{
		$this->renderDetails(fn () => $this->model->getRandomAnime());
	}
}
