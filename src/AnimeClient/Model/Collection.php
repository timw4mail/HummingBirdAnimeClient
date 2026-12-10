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

namespace Aviat\AnimeClient\Model;

use Aviat\Ion\Di\ContainerInterface;
use PDOException;
use Query\QueryBuilderInterface;

use function Query;

/**
 * Base model for anime and manga collections
 */
class Collection extends DB
{
	/**
	 * The query builder object
	 */
	protected null|QueryBuilderInterface $db;

	/**
	 * Create a new collection object
	 */
	public function __construct(ContainerInterface $container)
	{
		parent::__construct($container);
		$this->init();
	}

	/**
	 * Initialize the database connection
	 */
	protected function init(): void
	{
		try
		{
			$this->db = Query($this->dbConfig);
		}
		catch (PDOException $e)
		{
			$this->container->getLogger()?->warning('Database connection failed, falling back to in-memory SQLite', [
				'exception' => $e->getMessage(),
			]);
			$this->db = Query([
				'type' => 'sqlite',
				'file' => ':memory:',
			]);
		}

		// Is database valid? If not, set a flag so the
		// app can be run without a valid database
		if ($this->dbConfig['type'] === 'sqlite')
		{
			$dbFileName = $this->dbConfig['file'];

			if ($dbFileName !== ':memory:')
			{
				$header = '';
				if (is_readable($dbFileName))
				{
					$handle = @fopen($dbFileName, 'rb');
					if ($handle !== false)
					{
						$bytes = fread($handle, 16);
						fclose($handle);
						$header = $bytes !== false ? $bytes : '';
					}
				}

				$this->db = str_starts_with($header, 'SQLite format 3') ? $this->db : null;
			}
		}
	}
}

// End of Collection.php
