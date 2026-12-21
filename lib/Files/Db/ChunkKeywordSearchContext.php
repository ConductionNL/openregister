<?php

/**
 * OpenRegister ChunkKeywordSearchContext
 *
 * What the chunk keyword search logs with and stems with.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The logger and the stemming configuration of the chunk keyword search.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class ChunkKeywordSearchContext {

	/**
	 * Logs a search that falls back to empty; a null logger when none was given.
	 *
	 * @var LoggerInterface
	 */
	public LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface|null         $logger     Logs a search that falls back to empty; none logs nothing.
	 * @param TextSearchConfiguration|null $textSearch The configuration ranked search also stems with on PostgreSQL; none keeps `simple` alone.
	 */
	public function __construct(
		?LoggerInterface $logger,
		public ?TextSearchConfiguration $textSearch = null,
	) {
		$this->logger = $logger ?? new NullLogger();
	}//end __construct()
}//end class
