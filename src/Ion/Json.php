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

namespace Aviat\Ion;

use Aviat\Ion\Type\StringType;
use InvalidArgumentException;

/**
 * Helper class for json convenience methods
 */
class Json
{
	/**
	 * Encode data in json format
	 *
	 * @param int<1, max> $depth
	 */
	public static function encode(mixed $data, int $options = 0, int $depth = 512): string
	{
		try
		{
			return json_encode($data, $options | JSON_THROW_ON_ERROR, $depth);
		}
		catch (\JsonException $e)
		{
			throw new JsonException(self::formatError($e->getCode(), $e->getMessage()), $e->getCode(), $e);
		}
	}

	/**
	 * Encode data in json format and save to a file
	 *
	 * @param int $jsonOptions - Options to pass to json_encode
	 * @param int $fileOptions - Options to pass to file_put_contents
	 * @throws JsonException
	 */
	public static function encodeFile(
		string $filename,
		mixed $data,
		int $jsonOptions = 0,
		int $fileOptions = 0,
	): int {
		$json = self::encode($data, $jsonOptions);

		$res = file_put_contents($filename, $json, $fileOptions);
		if ($res === false)
		{
			throw new JsonException("Failed to write JSON file: {$filename}");
		}

		return $res;
	}

	/**
	 * Decode data from json
	 *
	 * @param int<1, max> $depth
	 */
	public static function decode(
		null|string $json,
		bool $assoc = true,
		int $depth = 512,
		int $options = 0,
	): mixed {
		// Don't try to decode null
		if ($json === null)
		{
			return null;
		}

		try
		{
			return json_decode($json, $assoc, $depth, $options | JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $e)
		{
			throw new JsonException(self::formatError($e->getCode(), $e->getMessage()), $e->getCode(), $e);
		}
	}

	/**
	 * Decode json data loaded from the passed filename
	 *
	 * @param int<1, max> $depth
	 */
	public static function decodeFile(
		string $filename,
		bool $assoc = true,
		int $depth = 512,
		int $options = 0,
	): mixed {
		if (! is_file($filename) || ! is_readable($filename))
		{
			throw new JsonException("Unable to read JSON file: {$filename}");
		}

		$rawJson = file_get_contents($filename);
		if ($rawJson === false)
		{
			throw new JsonException("Unable to read JSON file: {$filename}");
		}

		return self::decode($rawJson, $assoc, $depth, $options);
	}

	/**
	 * Determines whether a string is valid json
	 */
	public static function isJson(string $string): bool
	{
		return json_validate($string);
	}

	/**
	 * Format a JSON error with its constant name
	 */
	protected static function formatError(int $error, string $message): string
	{
		$constant_map = [
			JSON_ERROR_NONE => 'JSON_ERROR_NONE',
			JSON_ERROR_DEPTH => 'JSON_ERROR_DEPTH',
			JSON_ERROR_STATE_MISMATCH => 'JSON_ERROR_STATE_MISMATCH',
			JSON_ERROR_CTRL_CHAR => 'JSON_ERROR_CTRL_CHAR',
			JSON_ERROR_SYNTAX => 'JSON_ERROR_SYNTAX',
			JSON_ERROR_UTF8 => 'JSON_ERROR_UTF8',
			JSON_ERROR_RECURSION => 'JSON_ERROR_RECURSION',
			JSON_ERROR_INF_OR_NAN => 'JSON_ERROR_INF_OR_NAN',
			JSON_ERROR_UNSUPPORTED_TYPE => 'JSON_ERROR_UNSUPPORTED_TYPE',
			JSON_ERROR_INVALID_PROPERTY_NAME => 'JSON_ERROR_INVALID_PROPERTY_NAME',
			JSON_ERROR_UTF16 => 'JSON_ERROR_UTF16',
			JSON_ERROR_NON_BACKED_ENUM => 'JSON_ERROR_NON_BACKED_ENUM',
		];

		$name = $constant_map[$error] ?? 'JSON_ERROR_UNKNOWN';

		return "{$name} - {$message}";
	}
}

// End of JSON.php
