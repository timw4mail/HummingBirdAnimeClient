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

namespace Aviat\AnimeClient\Model;

use Aviat\AnimeClient\Security\IpMatcher;
use Aviat\AnimeClient\Types\Config;
use Aviat\AnimeClient\Types\UndefinedPropertyException;
use Aviat\Ion\ConfigInterface;
use Aviat\Ion\Di\ContainerAware;
use InvalidArgumentException;

use function Aviat\AnimeClient\arrayToToml;
use function Aviat\Ion\_dir;

use const Aviat\AnimeClient\SETTINGS_MAP;

/**
 * Model for handling settings control panel
 */
final class Settings
{
	use ContainerAware;

	public function __construct(
		private readonly ConfigInterface $config,
	) {}

	/**
	 * @return array<string, mixed>
	 */
	public function getSettings(): array
	{
		$settings = [
			'config' => [],
		];

		foreach (SETTINGS_MAP as $file => $values)
		{
			if ($file === 'config')
			{
				$keys = array_keys($values);

				foreach ($keys as $key)
				{
					$settings['config'][$key] = $this->config->get($key);
				}
			}
			else
			{
				$settings[$file] = $this->config->get($file);
			}
		}

		return $settings;
	}

	/**
	 * @return array<mixed, array<string, array<string[]|array<string, mixed>[]|class-string<\memcached>[]|class-string<\redis>[]|bool|float|int|string|null>>>
	 */
	public function getSettingsForm(): array
	{
		$output = [];

		foreach ($this->getSettings() as $file => $values)
		{
			$values ??= [];

			foreach (SETTINGS_MAP[$file] as $key => $value)
			{
				if ($value['type'] === 'subfield')
				{
					$value = $this->populateSubfield(
						$value,
						is_array($values[$key] ?? null) ? $values[$key] : [],
						$file === 'rate_limit',
					);
				}

				if ($value['type'] === 'list')
				{
					$value['value'] = array_key_exists($key, $values) && is_array($values[$key])
						? $values[$key]
						: ($value['default'] ?? []);
				}
				else
				{
					$value['value'] = array_key_exists($key, $values) && is_scalar($values[$key])
						? $values[$key]
						: $value['default'] ?? '';
				}

				foreach (['readonly', 'disabled'] as $flag)
				{
					if (array_key_exists($flag, $value))
					{
						continue;
					}

					$value[$flag] = false;
				}

				$value['display'] ??= true;

				$output[$file][$key] = $value;
			}
		}

		return $output;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return mixed[]
	 */
	public function validateSettings(array $settings): array
	{
		if (isset($settings['rate_limit']) && is_array($settings['rate_limit']))
		{
			$settings['rate_limit'] = $this->normalizeRateLimitSettings($settings['rate_limit']);
		}

		$cfg = Config::check($settings);
		if (! is_iterable($cfg))
		{
			return [];
		}

		$looseConfig = [];
		$keyedConfig = [];

		// Convert 'boolean' values to true and false
		// Also order keys so they can be saved properly
		foreach ($cfg as $key => $val)
		{
			if (is_scalar($val))
			{
				$looseConfig[$key] = $this->normalizeScalarValue($val);
			}
			elseif (is_array($val) && ($val !== [] || $key === 'rate_limit'))
			{
				foreach ($val as $k => $v)
				{
					if (is_array($v))
					{
						$keyedConfig[$key][$k] = $this->normalizeArrayValues($v);
					}
					else
					{
						$keyedConfig[$key][$k] = $this->normalizeScalarValue($v);
					}
				}
			}
		}

		ksort($looseConfig);
		ksort($keyedConfig);

		$output = [];

		foreach ($looseConfig as $k => $v)
		{
			$output[$k] = $v;
		}

		foreach ($keyedConfig as $k => $v)
		{
			$output[$k] = $v;
		}

		return $output;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return bool
	 */
	public function saveSettingsFile(array $settings): bool
	{
		$configWrapped = count(array_keys($settings)) === 1 && array_key_exists('config', $settings);
		if ($configWrapped)
		{
			$settings = $settings['config'];
		}

		try {
			$settings = $this->validateSettings($settings);
		}
		catch (UndefinedPropertyException | InvalidArgumentException $e) {
			return false;
		}

		$root = $this->config->get('root') ?? dirname(__DIR__, 3);
		$savePath = _dir($root, 'app', 'config');
		$saveFile = _dir($savePath, 'admin-override.toml');

		if (! is_dir($savePath) || ! is_writable($savePath))
		{
			return false;
		}

		$tmpFile = tempnam($savePath, 'admin-override-');
		if ($tmpFile === false)
		{
			return false;
		}

		$saved = file_put_contents($tmpFile, arrayToToml($settings));
		if ($saved === false)
		{
			@unlink($tmpFile);

			return false;
		}

		if (! rename($tmpFile, $saveFile))
		{
			@unlink($tmpFile);

			return false;
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $fieldDef
	 * @param array<string, mixed> $currentValues
	 * @return array<string, mixed>
	 */
	private function populateSubfield(array $fieldDef, array $currentValues, bool $keepMissingDefaults): array
	{
		foreach ($fieldDef['fields'] as $k => $field)
		{
			$hasValue = array_key_exists($k, $currentValues);
			if (! $hasValue && ! $keepMissingDefaults)
			{
				unset($fieldDef['fields'][$k]);

				continue;
			}

			if (($field['type'] ?? '') === 'subfield')
			{
				$nestedValues = $hasValue && is_array($currentValues[$k]) ? $currentValues[$k] : [];
				$fieldDef['fields'][$k] = $this->populateSubfield($field, $nestedValues, $keepMissingDefaults);

				continue;
			}

			$fieldDef['fields'][$k]['disabled'] = false;
			$fieldDef['fields'][$k]['display'] = true;
			$fieldDef['fields'][$k]['readonly'] = false;
			$fieldDef['fields'][$k]['value'] = $hasValue
				? $currentValues[$k]
				: ($field['default'] ?? '');
		}

		return $fieldDef;
	}

	/**
	 * @param array<string, mixed> $rateLimit
	 * @return array<string, mixed>
	 */
	private function normalizeRateLimitSettings(array $rateLimit): array
	{
		if (array_key_exists('enabled', $rateLimit) && is_scalar($rateLimit['enabled']))
		{
			$rateLimit['enabled'] = (bool) $this->normalizeScalarValue($rateLimit['enabled']);
		}

		foreach (['blocked_ips', 'trusted_proxies'] as $listKey)
		{
			if (! array_key_exists($listKey, $rateLimit))
			{
				continue;
			}

			$raw = $rateLimit[$listKey];
			$items = is_string($raw)
				? (preg_split('/[\r\n,]+/', $raw) ?: [])
				: (is_array($raw) ? $raw : []);

			$normalized = [];
			foreach ($items as $item)
			{
				if (! is_string($item))
				{
					continue;
				}

				$trimmed = trim($item);
				if ($trimmed === '')
				{
					continue;
				}

				if (! IpMatcher::isValidPattern($trimmed))
				{
					throw new InvalidArgumentException("Invalid IP or CIDR range: {$trimmed}");
				}

				$normalized[] = $trimmed;
			}

			$rateLimit[$listKey] = $normalized;
		}

		if (isset($rateLimit['global']) && is_array($rateLimit['global']))
		{
			$rateLimit['global'] = $this->normalizeRateLimitBucket($rateLimit['global']);
		}

		if (isset($rateLimit['routes']) && is_array($rateLimit['routes']))
		{
			foreach ($rateLimit['routes'] as $routeName => $bucket)
			{
				if (is_array($bucket))
				{
					$rateLimit['routes'][$routeName] = $this->normalizeRateLimitBucket($bucket);
				}
			}
		}

		return $rateLimit;
	}

	/**
	 * @param array<string, mixed> $bucket
	 * @return array<string, int>
	 */
	private function normalizeRateLimitBucket(array $bucket): array
	{
		$normalized = [];
		foreach (['limit', 'window'] as $key)
		{
			if (! array_key_exists($key, $bucket))
			{
				continue;
			}

			$val = $bucket[$key];
			if (! is_int($val) && ! (is_string($val) && ctype_digit($val)))
			{
				throw new InvalidArgumentException("Rate limit {$key} must be a positive integer.");
			}

			$intVal = (int) $val;
			if ($intVal < 1)
			{
				throw new InvalidArgumentException("Rate limit {$key} must be at least 1.");
			}

			$normalized[$key] = $intVal;
		}

		return $normalized;
	}

	private function normalizeScalarValue(mixed $val): mixed
	{
		return match ($val)
		{
			'1' => true,
			'0' => false,
			default => $val,
		};
	}

	/**
	 * @param array<mixed> $values
	 * @return array<mixed>
	 */
	private function normalizeArrayValues(array $values): array
	{
		foreach ($values as $k => $v)
		{
			$values[$k] = is_array($v)
				? $this->normalizeArrayValues($v)
				: $this->normalizeScalarValue($v);
		}

		return $values;
	}
}
