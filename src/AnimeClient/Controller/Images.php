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
use Aviat\Ion\Attribute\Controller;
use Aviat\Ion\Attribute\Route;
use Throwable;

use function Aviat\AnimeClient\createPlaceholderImage;
use function Aviat\AnimeClient\getResponse;
use function in_array;

use const Aviat\AnimeClient\SLUG_PATTERN;

/**
 * Controller for handling routes that don't fit elsewhere
 */
#[Controller]
final class Images extends BaseController
{
	/**
	 * Get image covers from kitsu
	 *
	 * @param string $type The category of image
	 * @param string $file The filename to look for
	 * @param bool $display Whether to output the image to the server
	 * @throws Throwable
	 */
	#[Route('image_proxy', '/public/images/{type}/{file}', tokens: [
		'type' => SLUG_PATTERN,
		'file' => '[a-z0-9\-]+\.[a-z]{3,4}',
	])]
	public function cache(string $type, string $file, bool $display = true): void
	{
		$currentUrl = (string) $this->request->getUri();

		$kitsuUrl = 'https://media.kitsu.app/';
		$fileName = str_replace('-original', '', basename($file));
		$parts = explode('.', $fileName);
		if (count($parts) < 2)
		{
			$this->errorPage(400, 'Bad Request', 'Invalid image filename');

			return;
		}

		[$id, $ext] = $parts;

		if (! \function_exists('imagewebp'))
		{
			$this->container->getLogger()?->error('GD imagewebp function is not available');
			if ($display)
			{
				$this->errorPage(500, 'Image Processing Error', 'WebP support is not available.');
			}

			return;
		}

		$baseSavePath = $this->config->get('img_cache_path');

		// Kitsu doesn't serve webp, but for most use cases,
		// jpg is a safe assumption
		$tryJpg = ['anime', 'characters', 'manga', 'people'];
		if ($ext === 'webp' && in_array($type, $tryJpg, true))
		{
			$ext = 'jpg';
			$currentUrl = (string) preg_replace('/\.webp(\?.*)?$/', '.jpg$1', $currentUrl);
		}

		$typeMap = [
			'anime' => [
				'kitsuUrl' => "anime/poster_images/{$id}/medium.{$ext}",
				'width' => 220,
				'height' => 312,
			],
			'avatars' => [
				'kitsuUrl' => "users/avatars/{$id}/original.{$ext}",
				'width' => null,
				'height' => null,
			],
			'characters' => [
				'kitsuUrl' => "characters/images/{$id}/original.{$ext}",
				'width' => 225,
				'height' => 350,
			],
			'manga' => [
				'kitsuUrl' => "manga/poster_images/{$id}/medium.{$ext}",
				'width' => 220,
				'height' => 312,
			],
			'people' => [
				'kitsuUrl' => "people/images/{$id}/original.{$ext}",
				'width' => null,
				'height' => null,
			],
		];

		$imageType = $typeMap[$type] ?? null;

		if (null === $imageType)
		{
			$this->getPlaceholder($baseSavePath, 200, 200);

			return;
		}

		$kitsuUrl .= $imageType['kitsuUrl'];
		$width = $imageType['width'];
		$height = $imageType['height'] ?? 225;
		$targetDir = "{$baseSavePath}/{$type}";
		if (! is_dir($targetDir))
		{
			@mkdir($targetDir, 0o775, true);
		}

		$filePrefix = "{$targetDir}/{$id}";

		try
		{
			$response = getResponse($kitsuUrl);
		}
		catch (\Throwable $e)
		{
			$this->container->getLogger()?->warning('Failed to fetch remote image', [
				'url' => $kitsuUrl,
				'error' => $e->getMessage(),
			]);

			if ($display)
			{
				$this->getPlaceholder($targetDir, $width ?? 225, $height);
			}
			else
			{
				createPlaceholderImage($targetDir, $width ?? 225, $height);
			}

			return;
		}

		if ($response->getStatus() !== 200)
		{
			// Try a few different file types before giving up
			// webp => jpg => png => gif
			$nextType = [
				'jpg' => 'png',
				'png' => 'gif',
			];

			if ($display && array_key_exists($ext, $nextType))
			{
				$newUrl = (string) preg_replace(
					'/\.' . preg_quote($ext, '/') . '(\?.*)?$/',
					'.' . $nextType[$ext] . '$1',
					$currentUrl,
				);
				$this->redirect($newUrl, 303);

				return;
			}

			if ($display)
			{
				$this->getPlaceholder($targetDir, $width ?? 225, $height);
			}
			else
			{
				createPlaceholderImage($targetDir, $width ?? 225, $height);
			}

			return;
		}

		$data = $response->getBody()->buffer();

		$size = getimagesizefromstring($data);
		if ($size === false)
		{
			$this->container->getLogger()?->warning('Invalid image data from remote', ['url' => $kitsuUrl]);
			if ($display)
			{
				$this->getPlaceholder($targetDir, $width ?? 225, $height);
			}

			return;
		}

		[$origWidth] = $size;
		$gdImg = @imagecreatefromstring($data);
		if ($gdImg === false)
		{
			$this->container->getLogger()?->warning('Unable to decode image with GD', ['url' => $kitsuUrl]);
			if ($display)
			{
				$this->getPlaceholder($targetDir, $width ?? 225, $height);
			}

			return;
		}

		$resizedImg = imagescale($gdImg, $width ?? $origWidth);
		if ($resizedImg === false)
		{
			$this->container->getLogger()?->warning('Unable to scale image with GD', ['url' => $kitsuUrl]);
			if ($display)
			{
				$this->getPlaceholder($targetDir, $width ?? 225, $height);
			}

			return;
		}

		if ($ext === 'gif')
		{
			file_put_contents("{$filePrefix}.gif", $data);
			imagepalettetotruecolor($gdImg);
		}
		elseif ($ext === 'png' && \function_exists('imagepng'))
		{
			imagepng($resizedImg, "{$filePrefix}.png");
			file_put_contents("{$filePrefix}-original.png", $data);
		}

		// save the webp versions
		imagewebp($gdImg, "{$filePrefix}-original.webp");
		imagewebp($resizedImg, "{$filePrefix}.webp");

		// save the scaled jpeg file
		imagejpeg($resizedImg, "{$filePrefix}.jpg");

		// And the original
		file_put_contents("{$filePrefix}-original.jpg", $data);

		if ($display)
		{
			$contentType = $ext === 'webp'
				? 'image/webp'
				: $response->getHeader('content-type') ?? 'image/jpeg';

			$outputFile = str_contains($file, '-original')
				? "{$filePrefix}-original.{$ext}"
				: "{$filePrefix}.{$ext}";

			if (! is_file($outputFile))
			{
				$outputFile = "{$filePrefix}.jpg";
				$contentType = 'image/jpeg';
			}

			$contents = file_get_contents($outputFile);
			if ($contents === false)
			{
				$this->getPlaceholder($targetDir, $width ?? 225, $height);

				return;
			}

			header("Content-Type: {$contentType}");
			echo $contents;
		}
	}

	/**
	 * Get a placeholder for a missing image
	 */
	private function getPlaceholder(
		string $path,
		null|int $width = null,
		null|int $height = null,
	): void {
		$height ??= $width ?? 200;

		$filename = $path . '/placeholder.png';

		if (! file_exists($path . '/placeholder.png'))
		{
			createPlaceholderImage($path, $width ?? 200, $height);
		}

		$contents = file_get_contents($filename);
		if ($contents !== false)
		{
			header('Content-Type: image/png');
			echo $contents;
		}
	}
}
