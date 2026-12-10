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

use Aviat\AnimeClient\Controller as BaseController;
use Aviat\AnimeClient\Model\Anime as AnimeModel;
use Aviat\AnimeClient\Model\AnimeCollection as AnimeCollectionModel;
use Aviat\Ion\Attribute\Controller;
use Aviat\Ion\Attribute\Route;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;
use Aviat\Ion\Exception\DoubleRenderException;
use Aviat\Ion\Router\Exception\RouteNotFoundException;
use InvalidArgumentException;

use const Aviat\AnimeClient\ALPHA_SLUG_PATTERN;
use const Aviat\AnimeClient\NUM_PATTERN;

/**
 * Controller for Anime collection pages
 */
#[Controller('anime.collection')]
final class AnimeCollection extends BaseController
{
	/**
	 * The anime collection model
	 */
	private AnimeCollectionModel $animeCollectionModel;

	/**
	 * The anime API model
	 */
	private AnimeModel $animeModel;

	/**
	 * Constructor
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);

		$this->animeModel = $container->get('anime-model');
		$this->animeCollectionModel = $container->get('anime-collection-model');
		$this->baseData = array_merge($this->baseData, [
			'collection_type' => 'anime',
			'menu_name' => 'collection',
			'other_type' => 'manga',
			'url_type' => 'anime',
		]);
	}

	#[Route('anime.collection.redirect', '/anime-collection')]
	#[Route('anime.collection.redirect2', '/anime-collection/')]
	public function index(): void
	{
		$this->redirect('/anime-collection/view', 303);
	}

	/**
	 * Search for anime
	 *
	 * @throws DoubleRenderException
	 */
	#[Route('anime.collection.search', '/anime-collection/search')]
	public function search(): void
	{
		$queryParams = $this->request->getQueryParams();
		$query = (string) ($queryParams['query'] ?? '');
		if ($query === '')
		{
			$this->outputJSON([], 200);

			return;
		}

		$this->outputJSON($this->animeModel->search($query, inCollection: true), 200);
	}

	/**
	 * Show the anime collection page
	 *
	 * @throws ContainerException
	 * @throws InvalidArgumentException
	 * @throws NotFoundException
	 */
	#[Route('anime.collection.view', '/anime-collection/view{/view}', tokens: [
		'view' => ALPHA_SLUG_PATTERN,
	])]
	public function view(null|string $view = ''): void
	{
		$viewMap = [
			'' => 'cover',
			'list' => 'list',
		];

		$sections = array_merge(
			['All' => $this->animeCollectionModel->getFlatCollection()],
			$this->animeCollectionModel->getCollection(),
		);

		$this->outputHTML('collection/' . ($viewMap[$view ?? ''] ?? 'cover'), [
			'title' => $this->config->get('whose_list') . "'s Anime Collection",
			'sections' => $sections,
		]);
	}

	/**
	 * Show the anime collection add/edit form
	 *
	 * @throws ContainerException
	 * @throws InvalidArgumentException
	 * @throws NotFoundException
	 * @throws RouteNotFoundException
	 */
	#[Route('anime.collection.add.get', '/anime-collection/add')]
	#[Route('anime.collection.edit.get', '/anime-collection/edit/{id}', tokens: [
		'id' => NUM_PATTERN,
	])]
	public function form(null|string $id = null): void
	{
		$this->checkAuth();

		$this->setSessionRedirect();

		$action = $id === null ? 'Add' : 'Edit';
		$urlAction = strtolower($action);

		$item = [];
		if ($action === 'Edit')
		{
			$item = $this->animeCollectionModel->get($id);
			if ($item === [])
			{
				$this->notFound(
					$this->formatTitle(
						$this->config->get('whose_list') . "'s Anime Collection",
						'Edit',
						'Item Not Found',
					),
					'Collection Item Not Found',
				);
			}
		}

		$this->outputHTML('collection/' . $urlAction, [
			'action' => $action,
			'action_url' => $this->url->generate("anime.collection.{$urlAction}.post"),
			'title' => $this->formatTitle(
				$this->config->get('whose_list') . "'s Anime Collection",
				$action,
			),
			'media_items' => $this->animeCollectionModel->getMediaTypeList(),
			'item' => $item,
		]);
	}

	/**
	 * Update a collection item
	 *
	 * @throws ContainerException
	 * @throws InvalidArgumentException
	 * @throws NotFoundException
	 */
	#[Route('anime.collection.edit.post', '/anime-collection/edit', Route::POST)]
	public function edit(): void
	{
		$this->checkAuth();
		$this->update((array) $this->request->getParsedBody());
	}

	/**
	 * Add a collection item
	 *
	 * @throws ContainerException
	 * @throws InvalidArgumentException
	 * @throws NotFoundException
	 */
	#[Route('anime.collection.add.post', '/anime-collection/add', Route::POST)]
	public function add(): void
	{
		$this->checkAuth();

		$data = (array) $this->request->getParsedBody();
		if (array_key_exists('id', $data))
		{
			// Check for existing entry
			if ($this->animeCollectionModel->has($data['id']))
			{
				// Let's just update with the data we have
				// if the entry already exists.
				$data['hummingbird_id'] = $data['id'];
				unset($data['id'], $data['mal_id'], $data['search']);

				// Don't overwrite notes if the box is empty
				if (trim((string) ($data['notes'] ?? '')) === '')
				{
					unset($data['notes']);
				}

				$this->update($data);

				return;
			}

			$this->animeCollectionModel->add($data);

			// Verify the item was added
			if ($this->animeCollectionModel->wasAdded($data))
			{
				$this->setFlashMessage('Successfully added collection item', 'success');
				$this->sessionRedirect();

				return;
			}
		}

		$this->setFlashMessage('Failed to add collection item.', 'error');
		$this->redirect('/anime-collection/add', 303);
	}

	/**
	 * Remove a collection item
	 */
	#[Route('anime.collection.delete', '/anime-collection/delete', Route::POST)]
	public function delete(): void
	{
		$this->checkAuth();

		$data = (array) $this->request->getParsedBody();
		if (! array_key_exists('hummingbird_id', $data))
		{
			$this->setFlashMessage("Can't delete item that doesn't exist", 'error');
			$this->redirect('/anime-collection/view', 303);

			return;
		}

		$this->animeCollectionModel->delete($data);

		// Verify that item was actually deleted
		$this->animeCollectionModel->wasDeleted($data)
			? $this->setFlashMessage('Successfully removed anime from collection.', 'success')
			: $this->setFlashMessage('Failed to delete item from collection.', 'error');

		$this->redirect('/anime-collection/view', 303);
	}

	/**
	 * Update a collection item
	 *
	 * @param array<string, mixed> $data
	 */
	protected function update(array $data): void
	{
		if (array_key_exists('hummingbird_id', $data))
		{
			$this->animeCollectionModel->update($data);

			// Verify the item was actually updated
			$this->animeCollectionModel->wasUpdated($data)
				? $this->setFlashMessage('Successfully updated collection item.', 'success')
				: $this->setFlashMessage('Failed to update collection item.', 'error');
		}
		else
		{
			$this->setFlashMessage('No item id to update. Update failed.', 'error');
		}

		$this->sessionRedirect();
	}
}

// End of AnimeCollection.php
