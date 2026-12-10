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

namespace Aviat\Ion;

use Aviat\Ion\Exception\ImageCreationException;
use GdImage;

/**
 * A wrapper around GD functions to create images
 *
 * @property false|GdImage|null $img
 */
class ImageBuilder
{
	private GDImage|false $_img;

	private int $fontSize = 10;

	private function __construct(
		private int $width = 200,
		private int $height = 200,
	) {
		if ($this->width < 1 || $this->height < 1)
		{
			throw new ImageCreationException('Image dimensions must be positive');
		}

		$this->_img = imagecreatetruecolor($this->width, $this->height);
	}

	private function getImg(): GdImage
	{
		if ($this->_img instanceof GdImage)
		{
			return $this->_img;
		}

		throw new ImageCreationException('Invalid GD object');
	}

	public static function new(int $width = 200, int $height = 200): self
	{
		$i = new self($width, $height);
		if ($i->_img === false)
		{
			throw new ImageCreationException('Could not create image object');
		}

		return $i;
	}

	public function setFontSize(int $size): self
	{
		$this->fontSize = $size;

		return $this;
	}

	public function enableAlphaBlending(bool $enable): self
	{
		imagealphablending($this->getImg(), $enable);

		return $this;
	}

	public function addCenteredText(
		string $text,
		int $red,
		int $green,
		int $blue,
		int $alpha = -1,
	): self {
		// Create the font color
		$textColor = $this->allocateColor($red, $green, $blue, $alpha, 'Could not create image text color');

		// Generate placeholder text
		$fontWidth = imagefontwidth($this->fontSize);
		$fontHeight = imagefontheight($this->fontSize);
		$length = strlen($text);
		$textWidth = $length * $fontWidth;
		$fxPos = (int) ceil((imagesx($this->getImg()) - $textWidth) / 2);
		$fyPos = (int) ceil((imagesy($this->getImg()) - $fontHeight) / 2);

		// Add the image text
		imagestring($this->getImg(), $this->fontSize, $fxPos, $fyPos, $text, $textColor);

		return $this;
	}

	public function addBackgroundColor(int $red, int $green, int $blue, int $alpha = -1): self
	{
		$fillColor = $this->allocateColor($red, $green, $blue, $alpha, 'Failed to create image fill color');

		imagefill($this->getImg(), 0, 0, $fillColor);

		return $this;
	}

	public function savePng(string $savePath, bool $saveAlpha = true): bool
	{
		imagesavealpha($this->getImg(), $saveAlpha);

		return imagepng($this->getImg(), $savePath, 9);
	}

	private function allocateColor(
		int $red,
		int $green,
		int $blue,
		int $alpha,
		string $errorMessage,
	): int {
		$r = max(0, min(255, $red));
		$g = max(0, min(255, $green));
		$b = max(0, min(255, $blue));

		if ($alpha > -1)
		{
			$a = max(0, min(127, $alpha));
			$color = imagecolorallocatealpha($this->getImg(), $r, $g, $b, $a);
		}
		else
		{
			$color = imagecolorallocate($this->getImg(), $r, $g, $b);
		}

		if ($color === false)
		{
			throw new ImageCreationException($errorMessage);
		}

		return $color;
	}

	public function saveWebp(string $savePath): bool
	{
		return \function_exists('imagewebp') && imagewebp($this->getImg(), $savePath);
	}

	public function saveJpg(string $savePath): bool
	{
		return \function_exists('imagejpeg') && imagejpeg($this->getImg(), $savePath);
	}

	public function saveGif(string $savePath): bool
	{
		return \function_exists('imagegif') && imagegif($this->getImg(), $savePath);
	}
}
