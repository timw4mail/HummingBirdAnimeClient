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

use Aviat\AnimeClient\API\CacheTrait;
use Aviat\AnimeClient\Types\Config as ConfigType;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use ConsoleKit\Colors;
use ConsoleKit\Command;
use ConsoleKit\Widgets\Box;

use function Aviat\AnimeClient\loadConfig;
use function Aviat\AnimeClient\loadTomlFile;
use function Aviat\Ion\_dir;

use const Aviat\AnimeClient\SRC_DIR;

/**
 * Base class for console command setup
 */
abstract class BaseCommand extends Command
{
	use CacheTrait;

	use ContainerAware;

	/**
	 * Echo text in a box
	 *
	 * @param string|list<string> $message
	 */
	public function echoBox(
		string|array $message,
		string|int|null $fgColor = null,
		string|int|null $bgColor = null,
	): void {
		if (is_array($message))
		{
			$message = implode("\n", $message);
		}

		if ($fgColor !== null)
		{
			$fgColor = (int) $fgColor;
		}

		if ($bgColor !== null)
		{
			$bgColor = (int) $bgColor;
		}

		// Colorize the CLI output
		// the documented type for the function is wrong
		// @phpstan-ignore-next-line
		$message = Colors::colorize($message, $fgColor, $bgColor);

		// create the box
		$box = new Box($this->getConsole(), $message);

		$box->write();

		echo "\n";
	}

	public function echo(string $message): void
	{
		$this->_line($message);
	}

	public function echoSuccess(string $message): void
	{
		$this->_line($message, Colors::GREEN | Colors::BOLD, Colors::BLACK);
	}

	public function echoWarning(string $message): void
	{
		$this->_line($message, Colors::YELLOW | Colors::BOLD, Colors::BLACK);
	}

	public function echoWarningBox(string $message): void
	{
		$this->echoBox($message, Colors::YELLOW | Colors::BOLD, Colors::BLACK);
	}

	public function echoError(string $message): void
	{
		$this->_line($message, Colors::RED | Colors::BOLD, Colors::BLACK);
	}

	public function echoErrorBox(string $message): void
	{
		$this->echoBox($message, Colors::RED | Colors::BOLD, Colors::BLACK);
	}

	public function clearLine(): void
	{
		$this->getConsole()->write("\r\e[2K");
	}

	/**
	 * Setup the Di container
	 */
	public function setupContainer(): ContainerInterface
	{
		$APP_DIR = _dir(dirname(SRC_DIR, 2), 'app');
		$APPCONF_DIR = _dir($APP_DIR, 'appConf');
		$CONF_DIR = _dir($APP_DIR, 'config');
		$baseConfig = require _dir($APPCONF_DIR, 'base_config.php');

		$config = loadConfig($CONF_DIR);

		$overrideFile = _dir($CONF_DIR, 'admin-override.toml');
		$overrideConfig = file_exists($overrideFile)
			? loadTomlFile($overrideFile)
			: [];

		$configArray = array_replace_recursive($baseConfig, $config, $overrideConfig);
		$checkedConfig = ConfigType::check($configArray);

		$di = require "{$APP_DIR}/bootstrap.php";

		return $di(is_array($checkedConfig) ? $checkedConfig : $configArray);
	}

	private function _line(
		string $message,
		int|string|null $fgColor = null,
		int|string|null $bgColor = null,
	): void {
		if ($fgColor !== null)
		{
			$fgColor = (int) $fgColor;
		}

		if ($bgColor !== null)
		{
			$bgColor = (int) $bgColor;
		}

		// Colorize the CLI output
		// the documented type for the function is wrong
		// @phpstan-ignore-next-line
		$message = Colors::colorize($message, $fgColor, $bgColor);
		$this->getConsole()->writeln($message);
	}
}
