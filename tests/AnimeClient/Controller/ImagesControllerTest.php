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

namespace Aviat\AnimeClient\Tests\Controller;

use Aviat\AnimeClient\Controller\Images as ImagesController;
use Aviat\AnimeClient\Tests\AnimeClientTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
final class ImagesControllerTest extends AnimeClientTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		// Create Request/Response Objects
		$GLOBALS['_SERVER']['HTTP_REFERER'] = '';
		$this->setSuperGlobals([
			'_GET' => [],
			'_POST' => [],
			'_COOKIE' => [],
			'_SERVER' => $GLOBALS['_SERVER'],
			'_FILES' => [],
		]);

		$client = $this->createMock(\Amp\Http\Client\HttpClient::class);
		$client
			->method('request')
			->willReturnCallback(function () {
				$response = $this->createMock(\Amp\Http\Client\Response::class);
				$response->method('getStatus')->willReturn(200);
				$response->method('getHeader')->willReturn('image/jpeg');

				// A tiny valid JPEG
				$data = base64_decode(
					'/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAABAAEDAREAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAVAQEBAAAAAAAAAAAAAAAAAAAEBf/EABQRAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AVpkH/9k=',
				);
				$body = new \Amp\ByteStream\Payload($data);
				$response->method('getBody')->willReturn($body);

				return $response;
			});
		\Aviat\AnimeClient\getApiClient($client);
	}

	public function testCache(): void
	{
		$this->runCache('anime', '123.jpg');
	}

	public function testCacheManga(): void
	{
		$this->runCache('manga', '456.jpg');
	}

	public function testCacheAvatars(): void
	{
		$this->runCache('avatars', '123.jpg');
	}

	public function testCacheCharacters(): void
	{
		$this->runCache('characters', '123.jpg');
	}

	public function testCachePeople(): void
	{
		$this->runCache('people', '123.jpg');
	}

	public function testCacheNon200(): void
	{
		$client = $this->createMock(\Amp\Http\Client\HttpClient::class);
		$response = $this->createMock(\Amp\Http\Client\Response::class);
		$response->method('getStatus')->willReturn(404);
		$client->method('request')->willReturn($response);
		\Aviat\AnimeClient\getApiClient($client);

		$this->runCache('anime', 'missing.jpg');
	}

	public function testCacheNoDisplay(): void
	{
		$this->runCache('anime', '123.jpg', false);
	}

	public function testCacheWebp(): void
	{
		$this->runCache('anime', '123.webp', false, suppressErrors: true);
	}

	private function runCache(string $type, string $file, bool $display = true, bool $suppressErrors = false): void
	{
		$controller = new ImagesController($this->container);

		ob_start();
		try
		{
			if ($suppressErrors)
			{
				@$controller->cache($type, $file, $display);
			}
			else
			{
				$controller->cache($type, $file, $display);
			}
		}
		finally
		{
			ob_end_clean();
		}

		$this->assertTrue(true);
	}

	public function testCacheGif(): void
	{
		$client = $this->createMock(\Amp\Http\Client\HttpClient::class);
		$client
			->method('request')
			->willReturnCallback(function () {
				$response = $this->createMock(\Amp\Http\Client\Response::class);
				$response->method('getStatus')->willReturn(200);
				$response->method('getHeader')->willReturn('image/gif');

				// A tiny valid GIF
				$data = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
				$body = new \Amp\ByteStream\Payload($data);
				$response->method('getBody')->willReturn($body);

				return $response;
			});
		\Aviat\AnimeClient\getApiClient($client);

		$controller = new ImagesController($this->container);

		ob_start();
		@$controller->cache('anime', '123.gif', false);
		ob_end_clean();

		$this->assertTrue(true);
	}

	public function testCacheInvalidType(): void
	{
		$controller = new ImagesController($this->container);

		ob_start();
		@$controller->cache('invalid', '123.jpg', false);
		ob_end_clean();

		$this->assertTrue(true);
	}
}
