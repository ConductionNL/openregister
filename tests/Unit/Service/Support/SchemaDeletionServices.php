<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Support;

use OCA\OpenRegister\Service\SchemaCascadeRun;
use OCA\OpenRegister\Service\SchemaDeletionService;
use OCA\OpenRegister\Service\SchemaDeletionStores;
use OCA\OpenRegister\Service\SchemaTableEmptier;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Wires a SchemaDeletionService the way the container does, from a connection, the stores and a logger.
 */
final class SchemaDeletionServices {
	/**
	 * Build the service with its real cascade run and table emptier.
	 *
	 * @param IDBConnection        $db     The connection (usually a mock).
	 * @param SchemaDeletionStores $stores The mappers.
	 * @param LoggerInterface      $logger The logger.
	 *
	 * @return SchemaDeletionService
	 */
	public static function make(IDBConnection $db, SchemaDeletionStores $stores, LoggerInterface $logger): SchemaDeletionService {
		$cascades = new SchemaCascadeRun(emptier: new SchemaTableEmptier(db: $db, stores: $stores), logger: $logger);

		return new SchemaDeletionService(cascades: $cascades, stores: $stores, logger: $logger);
	}//end make()
}//end class
