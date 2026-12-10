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

use Aviat\AnimeClient\Types\User;
use Aviat\Ion\Transformer\AbstractTransformer;

use function Aviat\AnimeClient\formatDate;
use function Aviat\AnimeClient\friendlyTime;
use function Aviat\AnimeClient\getDateDiff;

/**
 * Transform user profile data for display
 *
 * @extends AbstractTransformer<User>
 */
final class UserTransformer extends AbstractTransformer
{
	/**
	 * @param array<string, mixed>|object $item
	 * @return User
	 */
	#[\Override]
	public function transform(array|object $item): User
	{
		$item = (array) $item;
		$base = $item['data']['findProfileBySlug'] ?? [];
		if (! is_array($base) || $base === [])
		{
			return User::from([]);
		}

		$favorites = $base['favorites']['nodes'] ?? [];
		$stats = $base['stats'] ?? [];
		$waifu = array_key_exists('waifu', $base) && $base['waifu'] !== null
			? [
				'label' => $base['waifuOrHusbando'] ?? '',
				'character' => $base['waifu'],
			] : [];

		$birthday = $base['birthday'] ?? null;
		$createdAt = $base['createdAt'] ?? null;

		return User::from([
			'about' => $base['about'] ?? '',
			'avatar' => $base['avatarImage']['original']['url'] ?? null,
			'birthday' => is_string($birthday) && $birthday !== ''
				? formatDate($birthday)
				. ' ('
				. friendlyTime(getDateDiff($birthday), 'year')
				. ')'
				: null,
			'joinDate' => is_string($createdAt) && $createdAt !== ''
				? formatDate($createdAt)
					. ' ('
					. friendlyTime(getDateDiff($createdAt), 'day')
					. ' ago)'
				: '',
			'gender' => $base['gender'] ?? null,
			'favorites' => $this->organizeFavorites(is_array($favorites) ? $favorites : []),
			'location' => $base['location'] ?? null,
			'name' => $base['name'] ?? '',
			'slug' => $base['slug'] ?? '',
			'stats' => $this->organizeStats(is_array($stats) ? $stats : []),
			'waifu' => $waifu,
			'website' => $base['siteLinks']['nodes'][0]['url'] ?? null,
		]);
	}

	/**
	 * Reorganize favorites data to be more useful
	 *
	 * @param array<mixed> $rawFavorites
	 * @return array<string, array<int|string, mixed>>
	 */
	private function organizeFavorites(array $rawFavorites): array
	{
		$output = [];

		foreach ($rawFavorites as $item)
		{
			if (! is_array($item) || ! is_array($item['item'] ?? null) || ! isset($item['item']['__typename']))
			{
				continue;
			}

			$type = strtolower($item['item']['__typename']);
			$output[$type][$item['id']] = $item['item'];
		}

		return $output;
	}

	/**
	 * @param array<string, mixed> $stats
	 * @return array<string, string>
	 */
	private function organizeStats(array $stats): array
	{
		$animeStats = [];
		$mangaStats = [];

		if (is_array($stats['animeAmountConsumed'] ?? null))
		{
			$animeStats = [
				'Time spent watching anime:' => friendlyTime($stats['animeAmountConsumed']['time'] ?? 0),
				'Anime series watched:' => number_format($stats['animeAmountConsumed']['media'] ?? 0),
				'Anime episodes watched:' => number_format($stats['animeAmountConsumed']['units'] ?? 0),
			];
		}

		if (is_array($stats['mangaAmountConsumed'] ?? null))
		{
			$mangaStats = [
				'Manga series read:' => number_format($stats['mangaAmountConsumed']['media'] ?? 0),
				'Manga chapters read:' => number_format($stats['mangaAmountConsumed']['units'] ?? 0),
			];
		}

		return array_merge($animeStats, $mangaStats);
	}
}
