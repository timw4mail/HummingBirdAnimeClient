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

namespace Aviat\AnimeClient\API\Kitsu\Transformer;

use Aviat\AnimeClient\Kitsu;
use Aviat\AnimeClient\Types\Person;
use Aviat\Ion\Transformer\AbstractTransformer;

/**
 * Data transformation class for people pages
 * @extends AbstractTransformer<Person>
 */
final class PersonTransformer extends AbstractTransformer
{
	/**
	 * @param array<string, mixed>|object $item
	 * @return Person
	 */
	#[\Override]
	public function transform(array|object $item): Person
	{
		$item = (array) $item;
		$data = $item['data']['findPersonBySlug'] ?? [];
		if (! is_array($data) || $data === [])
		{
			return Person::from([]);
		}

		$localized = is_array($data['names']['localized'] ?? null) ? $data['names']['localized'] : [];
		$canonicalKey = $data['names']['canonical'] ?? '';
		$localizedCopy = $localized;
		$canonicalName = $localized[$canonicalKey] ?? array_shift($localizedCopy) ?? '';

		$orgData = $this->organizeData($data);

		return Person::from([
			'id' => $data['id'] ?? '',
			'name' => $canonicalName,
			'birthday' => $data['birthday'] ?? null,
			'image' => Kitsu::getImage($data),
			'names' => array_diff($localized, [$canonicalName]),
			'description' => $data['description']['en'] ?? '',
			'characters' => $orgData['characters'],
			'staff' => $orgData['staff'],
		]);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, array<int|string, array<int|string, array<int|string, array<int|string, mixed>>>>>
	 */
	protected function organizeData(array $data): array
	{
		$output = [
			'characters' => [],
			'staff' => [],
		];

		$characters = [];
		$staff = [];

		if ((is_countable($data['mediaStaff']['nodes']) ? count($data['mediaStaff']['nodes']) : 0) > 0)
		{
			$roles = array_unique(array_column($data['mediaStaff']['nodes'], 'role'));

			foreach ($roles as $role)
			{
				$staff[$role] = [];
			}

			ksort($staff);

			foreach ($data['mediaStaff']['nodes'] as $staffing)
			{
				if (! is_array($staffing['media'] ?? null) || $staffing['media'] === [])
				{
					continue;
				}

				$media = $staffing['media'];
				$role = $staffing['role'];
				$title = $media['titles']['canonical'];
				$type = strtolower($media['type']);

				$staff[$role][$type][$media['id']] = [
					'id' => $media['id'],
					'title' => $title,
					'titles' => array_merge([$title], Kitsu::getFilteredTitles($media['titles'])),
					'image' => Kitsu::getPosterImage($media),
					'slug' => $media['slug'],
				];

				uasort($staff[$role][$type], static fn ($a, $b) => $a['title'] <=> $b['title']);
			}

			$output['staff'] = $staff;
		}

		if ((is_countable($data['voices']['nodes']) ? count($data['voices']['nodes']) : 0) > 0)
		{
			foreach ($data['voices']['nodes'] as $voicing)
			{
				if ($voicing === null)
				{
					continue;
				}

				$character = $voicing['mediaCharacter']['character'] ?? null;
				$rawMedia = $voicing['mediaCharacter']['media'] ?? null;
				if (! is_array($character) || ! isset($character['id']) || ! is_array($rawMedia))
				{
					continue;
				}

				$charId = $character['id'];
				$role = strtolower((string) ($voicing['mediaCharacter']['role'] ?? ''));

				$media = [
					'id' => $rawMedia['id'],
					'slug' => $rawMedia['slug'],
					'image' => Kitsu::getPosterImage($rawMedia),
					'titles' => array_merge(
						[$rawMedia['titles']['canonical']],
						Kitsu::getFilteredTitles($rawMedia['titles']),
					),
				];

				if (! array_key_exists($role, $characters))
				{
					$characters[$role] = [];
				}

				if (! array_key_exists($charId, $characters[$role]))
				{
					$characters[$role][$charId] = [
						'character' => [
							'id' => $character['id'],
							'slug' => $character['slug'],
							'image' => Kitsu::getImage($character),
							'canonicalName' => $character['names']['canonical'],
						],
						'media' => [
							$media['id'] => $media,
						],
					];
				}
				else
				{
					$characters[$role][$charId]['media'][$media['id']] = $media;
				}
			}

			foreach ($characters as $role => $_)
			{
				// Sort the characters by name
				uasort(
					$characters[$role],
					static fn ($a, $b) => $a['character']['canonicalName'] <=> $b['character']['canonicalName'],
				);

				// Sort the media for the character
				foreach ($characters[$role] as $charId => $__)
				{
					uasort(
						$characters[$role][$charId]['media'],
						static fn ($a, $b) => $a['titles'][0] <=> $b['titles'][0],
					);
				}
			}

			krsort($characters);

			$output['characters'] = $characters;
		}

		return $output;
	}
}
