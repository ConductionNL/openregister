<?php

/**
 * ResolvedScan: a plan scan bound to its schema, table and the caller's access.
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

/**
 * What a plan's `Scan` reads once resolved: the schema and its table, and the caller's access to it.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ResolvedScan {

	/**
	 * Bind a scan.
	 *
	 * @param ScanSubject $subject The schema and table scanned
	 * @param ScanAccess  $access  The caller's organisation scope and row rule
	 */
	public function __construct(
		public readonly ScanSubject $subject,
		public readonly ScanAccess $access,
	) {
	}//end __construct()
}//end class
