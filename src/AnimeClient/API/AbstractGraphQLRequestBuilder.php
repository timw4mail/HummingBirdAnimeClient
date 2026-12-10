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

namespace Aviat\AnimeClient\API;

use Amp\Http\Client\Request;
use Aviat\Ion\Di\ContainerAware;
use Aviat\Ion\Di\ContainerInterface;
use Aviat\Ion\Json;
use Aviat\Ion\JsonException;
use LogicException;
use Throwable;

use function Aviat\AnimeClient\getResponse;

/**
 * Shared base class for GraphQL API request builders (Kitsu, AniList)
 */
abstract class AbstractGraphQLRequestBuilder extends APIRequestBuilder
{
	use ContainerAware;

	/**
	 * Human-readable API name for error messages and logs
	 */
	protected string $apiName = 'API';

	/**
	 * Logger channel for GraphQL operations
	 */
	protected string $graphqlLogChannel = 'default';

	public function __construct(ContainerInterface $container)
	{
		$this->setContainer($container);
	}

	/**
	 * Apply common request options (form_params, query, body, headers)
	 *
	 * @param array<string, mixed> $options
	 */
	protected function applyRequestOptions(APIRequestBuilder $request, array $options): APIRequestBuilder
	{
		if (array_key_exists('form_params', $options))
		{
			$request = $request->setFormFields($options['form_params']);
		}

		if (array_key_exists('query', $options))
		{
			$request = $request->setQuery($options['query']);
		}

		if (array_key_exists('body', $options))
		{
			$request = $request->setJsonBody($options['body']);
		}

		if (array_key_exists('headers', $options))
		{
			$request = $request->setHeaders($options['headers']);
		}

		return $request;
	}

	/**
	 * Load a GraphQL file and build the JSON request payload
	 *
	 * @param array<string, mixed> $variables
	 * @return array<string, mixed>
	 */
	protected function loadGraphQLPayload(string $subdir, string $name, array $variables = []): array
	{
		$file = realpath("{$this->filePath}/{$subdir}/{$name}.graphql");
		if ($file === false || ! file_exists($file))
		{
			$kind = $subdir === 'Mutations' ? 'mutation' : 'query';

			throw new LogicException("GraphQL {$kind} file does not exist.");
		}

		$query = file_get_contents($file);
		if ($query === false)
		{
			throw new LogicException("Unable to read GraphQL file: {$file}");
		}

		$body = [
			'query' => $query,
		];

		if ($variables !== [])
		{
			$body['variables'] = $variables;
		}

		return $body;
	}

	/**
	 * Execute a GraphQL request and validate HTTP status, JSON, and GraphQL errors
	 *
	 * @return array<string, mixed>
	 * @throws FailedResponseException
	 */
	protected function executeGraphQL(Request $request, string $operation): array
	{
		$logger = $this->container->getLogger($this->graphqlLogChannel);

		try
		{
			$response = getResponse($request);
			$status = $response->getStatus();
			$rawBody = $response->getBody()->buffer();
		}
		catch (Throwable $e)
		{
			$logger?->error("{$this->apiName} GraphQL transport error", [
				'operation' => $operation,
				'exception' => $e->getMessage(),
			]);

			throw new FailedResponseException(
				"{$this->apiName} GraphQL {$operation} failed: {$e->getMessage()}",
				0,
				$e,
			);
		}

		if ($status < 200 || $status >= 300)
		{
			$logger?->warning("Non-2xx response for {$this->apiName} GraphQL call", [
				'operation' => $operation,
				'status' => $status,
				'body' => mb_substr($rawBody, 0, 500),
			]);

			throw new FailedResponseException(
				"{$this->apiName} GraphQL {$operation} returned HTTP {$status}",
				$status,
			);
		}

		try
		{
			$decoded = Json::decode($rawBody);
		}
		catch (JsonException $e)
		{
			$logger?->error("Invalid JSON in {$this->apiName} GraphQL response", [
				'operation' => $operation,
				'status' => $status,
				'error' => $e->getMessage(),
				'body' => mb_substr($rawBody, 0, 500),
			]);

			throw new FailedResponseException(
				"Invalid JSON from {$this->apiName} GraphQL {$operation}: {$e->getMessage()}",
				$status,
				$e,
			);
		}

		if (! is_array($decoded))
		{
			throw new FailedResponseException(
				"Unexpected non-object JSON from {$this->apiName} GraphQL {$operation}",
				$status,
			);
		}

		if (isset($decoded['errors']) && is_array($decoded['errors']) && $decoded['errors'] !== [])
		{
			$logger?->warning("{$this->apiName} GraphQL returned errors", [
				'operation' => $operation,
				'errors' => $decoded['errors'],
			]);

			$firstMsg = $decoded['errors'][0]['message'] ?? $decoded['errors'][0]['title'] ?? 'GraphQL error';

			throw new FailedResponseException(
				"{$this->apiName} GraphQL {$operation} error: {$firstMsg}",
				$status,
			);
		}

		return $decoded;
	}
}
