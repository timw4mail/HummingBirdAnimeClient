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
use Aviat\AnimeClient\API\Kitsu\Transformer\PersonTransformer;
use Aviat\AnimeClient\Controller as BaseController;
use Aviat\Ion\Attribute\Controller;
use Aviat\Ion\Attribute\Route;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Di\Exception\ContainerException;
use Aviat\Ion\Di\Exception\NotFoundException;

use const Aviat\AnimeClient\SLUG_PATTERN;

/**
 * Controller for People pages
 */
#[Controller]
final class People extends BaseController
{
	private Model $model;

	/**
	 * People constructor.
	 *
	 * @throws ContainerException
	 * @throws NotFoundException
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);
		$this->model = $container->get('kitsu-model');
	}

	/**
	 * Show information about a person
	 */
	#[Route('person', '/people/{slug}', tokens: [
		'slug' => SLUG_PATTERN,
	])]
	public function index(string $slug): void
	{
		$rawData = $this->model->getPerson($slug);
		$maybePerson = $rawData['data']['findPersonBySlug'] ?? [];

		if ($maybePerson === [])
		{
			$this->notFound(
				$this->formatTitle(
					'People',
					'Person not found',
				),
				'Person Not Found',
			);
		}

		$data = new PersonTransformer()
			->transform($rawData)
			->toArray();

		$this->outputHTML('person/details', [
			'title' => $this->formatTitle(
				'People',
				$data['name'],
			),
			'data' => $data,
		]);
	}
}
