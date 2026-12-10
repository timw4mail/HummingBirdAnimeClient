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

use Aviat\AnimeClient\API\Kitsu\Transformer\AnimeListTransformer;
use Aviat\AnimeClient\API\Kitsu\Transformer\MangaListTransformer;
use Aviat\AnimeClient\Controller as BaseController;
use Aviat\AnimeClient\Model\Anime as AnimeModel;
use Aviat\AnimeClient\Model\Manga as MangaModel;
use Aviat\AnimeClient\Types\AbstractType;
use Aviat\AnimeClient\Types\FormItem;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use TypeError;

/**
 * Shared base controller for Anime and Manga list operations
 */
abstract class AbstractMediaController extends BaseController
{
	/**
	 * Lowercase media type slug ('anime' or 'manga')
	 */
	abstract protected function mediaType(): string;

	/**
	 * Return the concrete media model
	 */
	abstract protected function mediaModel(): AnimeModel|MangaModel;

	/**
	 * Shared JSON search handler
	 */
	protected function handleSearch(): void
	{
		$queryParams = $this->request->getQueryParams();
		$query = (string) ($queryParams['query'] ?? '');
		if ($query === '')
		{
			$this->outputJSON([], 200);

			return;
		}

		$this->outputJSON($this->mediaModel()->search($query), 200);
	}

	/**
	 * Shared add POST handler
	 */
	protected function handleAdd(): void
	{
		$this->checkAuth();

		$type = $this->mediaType();
		$data = (array) $this->request->getParsedBody();

		if (($data['mal_id'] ?? null) === null)
		{
			unset($data['mal_id']);
		}

		if (! array_key_exists('id', $data))
		{
			$this->redirect("{$type}/add", 303);

			return;
		}

		$result = $this->mediaModel()->createItem($data);

		if ($result)
		{
			$this->setFlashMessage("Added new {$type} to list", 'success');
			$this->cache->clear();
		}
		else
		{
			$this->setFlashMessage("Failed to add new {$type} to list", 'error');
		}

		$this->sessionRedirect();
	}

	/**
	 * Shared form update POST handler
	 */
	protected function handleFormUpdate(AnimeListTransformer|MangaListTransformer $transformer): void
	{
		$this->checkAuth();

		$type = $this->mediaType();
		$data = (array) $this->request->getParsedBody();
		$postData = $transformer->untransform($data);
		$result = $this->mediaModel()->updateItem(FormItem::from($postData));

		if ($result['statusCode'] === 200)
		{
			$anilistWarning = $result['anilistWarning'] ?? null;
			$msg = $anilistWarning !== null
				? "Successfully updated {$type} (note: {$anilistWarning})."
				: "Successfully updated {$type}.";
			$this->setFlashMessage($msg, 'success');
			$this->cache->clear();
		}
		else
		{
			$this->setFlashMessage("Failed to update {$type}.", 'error');
		}

		$this->sessionRedirect();
	}

	/**
	 * Shared progress increment POST handler
	 */
	protected function handleIncrement(): void
	{
		$this->checkAuth();

		$contentType = $this->request->getHeaderLine('content-type');
		if (str_contains($contentType, 'application/json'))
		{
			try
			{
				$data = Json::decode((string) $this->request->getBody());
			}
			catch (JsonException)
			{
				$this->outputJSON(['error' => 'Invalid JSON payload'], 400);

				return;
			}
		}
		else
		{
			$data = (array) $this->request->getParsedBody();
		}

		if (! is_array($data) || $data === [])
		{
			$this->outputJSON(['error' => 'Empty request payload'], 400);

			return;
		}

		$response = $this->mediaModel()->incrementItem(FormItem::from($data));

		if ($response['statusCode'] === 200)
		{
			$this->cache->clear();
		}

		$this->outputJSON($response['body'], $response['statusCode']);
	}

	/**
	 * Shared delete POST handler
	 */
	protected function handleDelete(): void
	{
		$this->checkAuth();

		$type = $this->mediaType();
		$body = (array) $this->request->getParsedBody();
		$response = $this->mediaModel()->deleteItem(FormItem::from($body));

		if ($response)
		{
			$this->setFlashMessage("Successfully deleted {$type}.", 'success');
			$this->cache->clear();
		}
		else
		{
			$this->setFlashMessage("Failed to delete {$type}.", 'error');
		}

		$this->sessionRedirect();
	}

	/**
	 * Shared media details / random renderer
	 *
	 * @param callable(): AbstractType $fetcher
	 */
	protected function renderDetails(callable $fetcher): void
	{
		$type = $this->mediaType();
		$label = ucfirst($type);

		try
		{
			$data = $fetcher();

			if ($data->isEmpty())
			{
				$this->notFound(
					$this->config->get('whose_list')
					. "'s {$label} List &middot; {$label} &middot; {$label} not found",
					"{$label} Not Found",
				);
			}

			$this->outputHTML("{$type}/details", [
				'title' => $this->formatTitle(
					$this->config->get('whose_list') . "'s {$label} List",
					$label,
					(string) ($data['title'] ?? ''),
				),
				'data' => $data,
			]);
		}
		catch (TypeError)
		{
			$this->notFound(
				$this->config->get('whose_list')
				. "'s {$label} List &middot; {$label} &middot; {$label} not found",
				"{$label} Not Found",
			);
		}
	}
}
