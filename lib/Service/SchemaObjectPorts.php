<?php

/**
 * The Core object ports a schema-wide delete goes through: the tables, the reader and the access check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;

/**
 * The Core object ports a schema-wide delete goes through: the tables, the reader and the access check.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final readonly class SchemaObjectPorts {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ObjectTablesInterface $tables Names, checks, empties and drops the magic tables.
	 * @param ObjectReaderInterface $reader Reads and counts the rows of a magic table.
	 * @param ObjectAccessInterface $access Refuses a whole-table delete over an archived or frozen row.
	 */
	public function __construct(
		public ObjectTablesInterface $tables,
		public ObjectReaderInterface $reader,
		public ObjectAccessInterface $access,
	) {
	}//end __construct()
}//end class
