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

use Aviat\AnimeClient\API\Kitsu\Transformer\MangaListTransformer;
use Aviat\AnimeClient\API\Mapping\MangaReadingStatus;
use Aviat\AnimeClient\Model\Manga as MangaModel;
use Aviat\Ion\Attribute\Controller;
use Aviat\Ion\Attribute\Route;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;

use const Aviat\AnimeClient\ALPHA_SLUG_PATTERN;
use const Aviat\AnimeClient\SLUG_PATTERN;

/**
 * Controller for manga list
 */
#[Controller('manga')]
final class Manga extends AbstractMediaController
{
	/**
	 * The manga model
	 */
	protected MangaModel $model;

	/**
	 * Constructor
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);

		$this->model = $container->get('manga-model');
		$this->baseData = array_merge($this->baseData, [
			'menu_name' => 'manga_list',
			'other_type' => 'anime',
			'url_type' => 'manga',
		]);
	}

	#[\Override]
	protected function mediaType(): string
	{
		return 'manga';
	}

	#[\Override]
	protected function mediaModel(): MangaModel
	{
		return $this->model;
	}

	/**
	 * Get a section of the manga list
	 */
	#[Route('manga.list', '/manga/{status}{/view}', tokens: [
		'status' => ALPHA_SLUG_PATTERN,
		'view' => ALPHA_SLUG_PATTERN,
	])]
	public function index(string $status = 'all', null|string $view = ''): void
	{
		if (! in_array(
			$status,
			[
				'all',
				'reading',
				'plan_to_read',
				'dropped',
				'on_hold',
				'completed',
			],
			true,
		))
		{
			$this->errorPage(404, 'Not Found', 'Page not found');

			return;
		}

		$statusTitle = MangaReadingStatus::ROUTE_TO_TITLE[$status];

		$title = $this->formatTitle(
			$this->config->get('whose_list') . "'s Manga List",
			$statusTitle,
		);

		$view_map = [
			'' => 'cover',
			'list' => 'list',
		];

		$data = $status !== 'all'
			? [$statusTitle => $this->model->getList($statusTitle)]
			: $this->model->getList('All');

		$this->outputHTML('manga/' . ($view_map[$view ?? ''] ?? 'cover'), [
			'title' => $title,
			'sections' => $data,
		]);
	}

	/**
	 * Form to add a manga
	 */
	#[Route('manga.add.get', '/manga/add')]
	public function addForm(): void
	{
		$this->checkAuth();

		$statuses = MangaReadingStatus::KITSU_TO_TITLE;

		$this->setSessionRedirect();
		$this->outputHTML('manga/add', [
			'title' => $this->formatTitle(
				$this->config->get('whose_list') . "'s Manga List",
				'Add',
			),
			'action_url' => $this->url->generate('manga.add.post'),
			'status_list' => $statuses,
		]);
	}

	/**
	 * Add a manga to the list
	 */
	#[Route('manga.add.post', '/manga/add', Route::POST)]
	public function add(): void
	{
		$this->handleAdd();
	}

	/**
	 * Show the manga edit form
	 */
	#[Route('manga.edit', '/manga/edit/{id}/{status}', tokens: [
		'id' => SLUG_PATTERN,
		'status' => SLUG_PATTERN,
	])]
	public function edit(string $id, string $status = 'All'): void
	{
		$this->checkAuth();

		$item = $this->model->getItem($id);

		if ($item === [])
		{
			$this->notFound(
				$this->formatTitle(
					$this->config->get('whose_list') . "'s Manga List",
					'Edit',
					'Series not found',
				),
				'Series Not Found',
			);
		}

		$this->setSessionRedirect();
		$title = $this->formatTitle(
			$this->config->get('whose_list') . "'s Manga List",
			'Edit',
		);

		$this->outputHTML('manga/edit', [
			'title' => $title,
			'status_list' => MangaReadingStatus::KITSU_TO_TITLE,
			'item' => $item,
			'action' => $this->url->generate('manga.update.post'),
		]);
	}

	/**
	 * Search for a manga to add to the list
	 */
	#[Route('manga.search', '/manga/search')]
	public function search(): void
	{
		$this->handleSearch();
	}

	/**
	 * Update a manga item via a form submission
	 */
	#[Route('manga.update.post', '/manga/update_form', Route::POST)]
	public function formUpdate(): void
	{
		$this->handleFormUpdate(new MangaListTransformer());
	}

	/**
	 * Increment the progress of a manga item
	 */
	#[Route('manga.increment', '/manga/increment', Route::POST)]
	public function increment(): void
	{
		$this->handleIncrement();
	}

	/**
	 * Remove a manga from the list
	 */
	#[Route('manga.delete', '/manga/delete', Route::POST)]
	public function delete(): void
	{
		$this->handleDelete();
	}

	/**
	 * View details of a manga
	 */
	#[Route('manga.details', '/manga/details/{id}', tokens: [
		'id' => SLUG_PATTERN,
	])]
	public function details(string $id): void
	{
		$this->renderDetails(fn () => $this->model->getManga($id));
	}

	/**
	 * View details of a random manga
	 */
	#[Route('manga.random', '/manga/details/random')]
	public function random(): void
	{
		$this->renderDetails(fn () => $this->model->getRandomManga());
	}
}
