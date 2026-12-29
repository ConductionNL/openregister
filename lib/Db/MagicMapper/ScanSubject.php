<?php

/**
 * ScanSubject: the schema a scan reads and its magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Schema;

/**
 * The schema a scan reads, with the magic table that holds its objects.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanSubject {

	/**
	 * Name what a scan reads.
	 *
	 * @param Schema    $schema The scanned schema
	 * @param ScanTable $table  Its magic table
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly ScanTable $table,
	) {
	}//end __construct()
}//end class
