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

namespace Aviat\Ion\Router;

/**
 * Compiled route definition supporting required `{param}` and optional `{/param}` segments
 */
final readonly class Route
{
	public string $verb;

	private string $regex;

	/**
	 * @var list<string>
	 */
	private array $paramNames;

	/**
	 * @var array{int, int, int, int}
	 */
	private array $specificity;

	/**
	 * @param array<string, string> $tokens
	 */
	public function __construct(
		public string $name,
		public string $path,
		string $verb,
		public string $controller,
		public string $action,
		public array $tokens = [],
	) {
		$this->verb = strtolower($verb);
		[$this->regex, $this->paramNames, $this->specificity] = $this->compile($this->path, $this->tokens);
	}

	/**
	 * Match a normalized request path against this route
	 *
	 * @return array<string, string>|null Matched parameter map in path order, or null if no match
	 */
	public function matchPath(string $requestPath): null|array
	{
		if (preg_match($this->regex, $requestPath, $matches) !== 1)
		{
			return null;
		}

		$params = [];
		foreach ($this->paramNames as $param)
		{
			if (isset($matches[$param]) && $matches[$param] !== '')
			{
				$params[$param] = rawurldecode($matches[$param]);
			}
		}

		return $params;
	}

	/**
	 * Check whether an HTTP method is allowed by this route
	 */
	public function matchesVerb(string $method): bool
	{
		$normalized = strtolower($method);

		if ($this->verb === 'get' && $normalized === 'head')
		{
			return true;
		}

		return $this->verb === $normalized;
	}

	/**
	 * Generate a relative URL path for this route
	 *
	 * @param array<string, int|string> $data
	 */
	public function generate(array $data = []): string
	{
		$path = preg_replace_callback(
			'/\{\/([a-zA-Z_][a-zA-Z0-9_]*)\}|\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
			static function (array $matches) use ($data): string {
				if ($matches[1] !== '')
				{
					$key = $matches[1];
					if (array_key_exists($key, $data) && (string) $data[$key] !== '')
					{
						return '/' . rawurlencode((string) $data[$key]);
					}

					return '';
				}

				$key = $matches[2];
				if (array_key_exists($key, $data))
				{
					return rawurlencode((string) $data[$key]);
				}

				return $matches[0];
			},
			$this->path,
		) ?? $this->path;

		return $path === '' ? '/' : $path;
	}

	/**
	 * Compare route specificity so more specific/static routes match first
	 */
	public function compareSpecificity(self $other): int
	{
		// Higher tuple values sort earlier (descending)
		return $other->specificity <=> $this->specificity;
	}

	/**
	 * Compile the route pattern into a PCRE regex and calculate specificity
	 *
	 * @param array<string, string> $tokens
	 * @return array{string, list<string>, array{int, int, int, int}}
	 */
	private function compile(string $path, array $tokens): array
	{
		$normalized = $path === '/' ? '/' : '/' . trim($path, '/');
		if ($normalized === '/')
		{
			return ['/\A\/\z/', [], [1, 0, 0, 1]];
		}

		$paramNames = [];
		$requiredCount = 0;
		$optionalCount = 0;
		$literalLength = 0;
		$regex = '';

		$parts = preg_split(
			'/(\{\/[a-zA-Z_][a-zA-Z0-9_]*\}|\{[a-zA-Z_][a-zA-Z0-9_]*\})/',
			$normalized,
			-1,
			PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY,
		);

		if ($parts === false)
		{
			return ['/\A' . preg_quote($normalized, '/') . '\z/', [], [1, 0, 0, strlen($normalized)]];
		}

		foreach ($parts as $part)
		{
			if (preg_match('/^\{\/([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $part, $m) === 1)
			{
				$name = $m[1];
				$paramNames[] = $name;
				$optionalCount++;
				$tokenPattern = $this->escapeTokenPattern($tokens[$name] ?? '[^/]+');
				$regex .= "(?:\\/(?P<{$name}>{$tokenPattern}))?";
			}
			elseif (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $part, $m) === 1)
			{
				$name = $m[1];
				$paramNames[] = $name;
				$requiredCount++;
				$tokenPattern = $this->escapeTokenPattern($tokens[$name] ?? '[^/]+');
				$regex .= "(?P<{$name}>{$tokenPattern})";
			}
			else
			{
				$literalLength += strlen($part);
				$regex .= preg_quote($part, '/');
			}
		}

		$segments = explode('/', trim($normalized, '/'));
		$staticSegments = 0;
		foreach ($segments as $segment)
		{
			if (! str_contains($segment, '{'))
			{
				$staticSegments++;
			}
		}

		$compiledRegex = "/\\A{$regex}\\z/";
		$specificity = [$staticSegments, -$requiredCount, -$optionalCount, $literalLength];

		return [$compiledRegex, $paramNames, $specificity];
	}

	/**
	 * Escape unescaped forward slashes in a token regex pattern
	 */
	private function escapeTokenPattern(string $pattern): string
	{
		return preg_replace_callback(
			'/\\\\.|(\\/)/',
			static fn (array $m): string => isset($m[1]) ? '\\/' : $m[0],
			$pattern,
		) ?? $pattern;
	}
}
