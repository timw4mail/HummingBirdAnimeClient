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
use Aviat\AnimeClient\Types\MangaPage;
use Aviat\Ion\Transformer\AbstractTransformer;

/**
 * Transformer for manga description page
 * @extends AbstractTransformer<MangaPage>
 */
final class MangaTransformer extends AbstractTransformer
{
	/**
	 * Convert raw api response to a more
	 * logical and workable structure
	 *
	 * @param array<string, mixed>|object $item API library item
	 */
	#[\Override]
	public function transform(array|object $item): MangaPage
	{
		$item = (array) $item;
		$base =
			$item['data']['findMangaBySlug']
				?? $item['data']['findMangaById']
				?? $item['data']['randomMedia']
				?? null;

		if (! is_array($base))
		{
			return MangaPage::from([]);
		}

		$characters = [];
		$links = [];
		$staff = [];
		$rawGenres = array_filter($base['categories']['nodes'] ?? [], static fn ($c) => $c !== null);
		$genres = array_values(array_filter(
			array_map(static fn ($genre) => $genre['title']['en'] ?? null, $rawGenres),
			static fn ($g) => is_string($g) && $g !== '',
		));
		sort($genres);

		$title = $base['titles']['canonical'] ?? '';
		$titles = Kitsu::getTitles($base['titles']);
		$titles_more = Kitsu::filterLocalizedTitles($base['titles']);

		if ((is_countable($base['characters']['nodes']) ? count($base['characters']['nodes']) : 0) > 0)
		{
			foreach ($base['characters']['nodes'] as $rawCharacter)
			{
				$type = mb_strtolower($rawCharacter['role']);
				if (! array_key_exists($type, $characters))
				{
					$characters[$type] = [];
				}

				$details = $rawCharacter['character'];
				if (! array_key_exists($details['id'], $characters[$type]))
				{
					$characters[$type][$details['id']] = [
						'image' => Kitsu::getImage($details),
						'name' => $details['names']['canonical'],
						'slug' => $details['slug'],
					];
				}
			}

			foreach (array_keys($characters) as $type)
			{
				if ($characters[$type] === [])
				{
					unset($characters[$type]);
					continue;
				}

				uasort($characters[$type], static fn ($a, $b) => $a['name'] <=> $b['name']);
			}

			krsort($characters);
		}

		if ((is_countable($base['staff']['nodes'] ?? null) ? count($base['staff']['nodes']) : 0) > 0)
		{
			foreach ($base['staff']['nodes'] as $staffing)
			{
				$person = $staffing['person'] ?? null;
				$role = $staffing['role'] ?? null;

				// If this person object is so broken as to not have a proper image object,
				// just skip it. No point in showing a role with nothing in it.
				if (
					! is_array($person)
					|| $person['id'] === null
					|| ($person['image'] ?? null) === null
					|| ! is_string($role)
				)
				{
					continue;
				}

				$canonicalKey = $person['names']['canonical'] ?? '';
				$name = $person['names']['localized'][$canonicalKey] ?? $canonicalKey;

				if (! array_key_exists($role, $staff))
				{
					$staff[$role] = [];
				}

				$staff[$role][$person['id']] = [
					'id' => $person['id'],
					'slug' => $person['slug'],
					'name' => $name,
					'image' => Kitsu::getImage($person),
				];
			}

			foreach (array_keys($staff) as $role)
			{
				usort($staff[$role], static fn ($a, $b) => $a['name'] <=> $b['name']);
			}

			ksort($staff);
		}

		if ((is_countable($base['mappings']['nodes']) ? count($base['mappings']['nodes']) : 0) > 0)
		{
			$links = Kitsu::mappingsToUrls(
				$base['mappings']['nodes'],
				"https://kitsu.app/manga/{$base['slug']}",
			);
		}

		$data = [
			'age_rating' => $base['ageRating'],
			'age_rating_guide' => $base['ageRatingGuide'],
			'characters' => $characters,
			'chapter_count' => $base['chapterCount'],
			'volume_count' => $base['volumeCount'],
			'cover_image' => Kitsu::getPosterImage($base),
			'genres' => $genres,
			'links' => $links,
			'manga_type' => $base['subtype'],
			'id' => $base['id'],
			'staff' => $staff,
			'status' => Kitsu::getPublishingStatus($base['startDate'], $base['endDate'])->value,
			'synopsis' => $base['description']['en'] ?? '',
			'title' => $title,
			'titles' => $titles,
			'titles_more' => $titles_more,
			'url' => "https://kitsu.app/manga/{$base['slug']}",
		];

		return MangaPage::from($data);
	}
}
