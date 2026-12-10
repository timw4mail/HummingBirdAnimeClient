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
use Aviat\AnimeClient\Types\AnimePage;
use Aviat\Ion\Transformer\AbstractTransformer;

/**
 * Transformer for anime description page
 * @extends AbstractTransformer<AnimePage>
 */
final class AnimeTransformer extends AbstractTransformer
{
	/**
	 * Convert raw api response to a more
	 * logical and workable structure
	 *
	 * @param array<string, mixed>|object $item API library item
	 */
	#[\Override]
	public function transform(array|object $item): AnimePage
	{
		$item = (array) $item;
		$base =
			$item['data']['findAnimeBySlug']
				?? $item['data']['findAnimeById']
				?? $item['data']['randomMedia']
				?? null;

		if (! is_array($base))
		{
			return AnimePage::from([]);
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
				$characters[$type][$details['id']] = [
					'image' => Kitsu::getImage($details),
					'name' => $details['names']['canonical'],
					'slug' => $details['slug'],
				];
			}

			foreach (array_keys($characters) as $type)
			{
				if ($characters[$type] === [])
				{
					unset($characters[$type]);
				}
				else
				{
					uasort($characters[$type], static fn ($a, $b) => $a['name'] <=> $b['name']);
				}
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
					'name' => $name,
					'image' => Kitsu::getImage($person),
					'slug' => $person['slug'],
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
				"https://kitsu.app/anime/{$base['slug']}",
			);
		}

		return AnimePage::from([
			'airDate' => Kitsu::formatAirDates($base['startDate'], $base['endDate']),
			'age_rating' => $base['ageRating'],
			'age_rating_guide' => $base['ageRatingGuide'],
			'characters' => $characters,
			'cover_image' => Kitsu::getPosterImage($base),
			'episode_count' => $base['episodeCount'],
			'episode_length' => $base['episodeLength'],
			'genres' => $genres,
			'links' => $links,
			'id' => $base['id'],
			'slug' => $base['slug'],
			'staff' => $staff,
			'show_type' => $base['subtype'],
			'status' => Kitsu::getAiringStatus($base['startDate'], $base['endDate'])->value,
			'streaming_links' => Kitsu::parseStreamingLinks($base['streamingLinks']['nodes'] ?? []),
			'synopsis' => $base['description']['en'] ?? '',
			'title' => $title,
			'titles' => $titles,
			'titles_more' => $titles_more,
			'total_length' => $base['totalLength'],
			'trailer_id' => $base['youtubeTrailerVideoId'],
			'url' => "https://kitsu.app/anime/{$base['slug']}",
		]);
	}
}
