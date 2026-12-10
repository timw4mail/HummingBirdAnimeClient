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

namespace Aviat\Ion\View;

use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use InvalidArgumentException;
use Laminas\Diactoros\Response\HtmlResponse;
use Throwable;

use const EXTR_OVERWRITE;

/**
 * View class for outputting HTML
 */
class HtmlView extends HttpView
{
	use ContainerAware;

	/**
	 * Data to send to every template
	 * @var array<string, mixed> $baseData
	 */
	protected array $baseData = [];

	/**
	 * Response mime type
	 */
	protected string $contentType = 'text/html';

	/**
	 * Whether to 'minify' the html output
	 */
	protected bool $shouldMinify = false;

	/**
	 * Create the Html View
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct();

		$this->setContainer($container);
		$this->response = new HtmlResponse('');
	}

	/**
	 * Set data to pass to every template
	 *
	 * @param array<string, mixed> $data - Keys are variable names
	 */
	public function setBaseData(array $data): self
	{
		$this->baseData = $data;

		return $this;
	}

	/**
	 * Should the html be 'minified'?
	 */
	public function setMinify(bool $shouldMinify): self
	{
		$this->shouldMinify = $shouldMinify;

		return $this;
	}

	/**
	 * Render a basic html Template
	 *
	 * @param array<string, mixed> $data
	 * @throws Throwable
	 */
	public function renderTemplate(string $path, array $data = []): string
	{
		if (! is_file($path))
		{
			throw new InvalidArgumentException("Template file does not exist: {$path}");
		}

		$data = array_merge($this->baseData, $data);

		return (function (string $__templatePath, array $__templateData): string {
			ob_start();
			try
			{
				extract($__templateData, EXTR_OVERWRITE);
				include $__templatePath;
				$rawBuffer = ob_get_clean();
				$buffer = $rawBuffer === false ? '' : $rawBuffer;
			}
			catch (Throwable $e)
			{
				ob_end_clean();

				throw $e;
			}

			// Very basic html minify, that won't affect content between html tags
			if ($this->shouldMinify)
			{
				$buffer = preg_replace('/>\s+</', '> <', $buffer) ?? $buffer;
			}

			return $buffer;
		})($path, $data);
	}
}

// End of HtmlView.php
