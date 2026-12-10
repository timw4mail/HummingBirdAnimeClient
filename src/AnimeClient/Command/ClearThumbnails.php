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

namespace Aviat\AnimeClient\Command;

/**
 * Clears out image cache directories
 */
class ClearThumbnails extends BaseCommand
{
	/**
	 * @param array<mixed> $args
	 * @param array<mixed> $options
	 * @return void
	 */
	#[\Override]
	public function execute(array $args, array $options = []): void
	{
		$this->clearThumbs();
		$this->echoBox('All cached images have been removed');
	}

	private function clearThumbs(): void
	{
		$imgDir = $this->container !== null
			? (string) $this->container->get('config')->get('img_cache_path')
			: dirname(__DIR__, 3) . '/public/images';

		$subDirs = [
			'anime' => ['jpg', 'png', 'webp'],
			'avatars' => ['gif', 'jpg', 'png', 'webp'],
			'characters' => ['jpg', 'png', 'webp'],
			'manga' => ['jpg', 'png', 'webp'],
			'people' => ['jpg', 'png', 'webp'],
		];

		foreach ($subDirs as $dir => $extensions)
		{
			$targetDir = rtrim($imgDir, '/') . '/' . $dir;
			if (! is_dir($targetDir))
			{
				continue;
			}

			foreach ($extensions as $ext)
			{
				$files = glob("{$targetDir}/*.{$ext}");
				if (! is_array($files))
				{
					continue;
				}

				foreach ($files as $file)
				{
					if (is_file($file) && ! @unlink($file))
					{
						$this->echoWarning("Failed to remove cached image: {$file}");
					}
				}
			}
		}
	}
}
