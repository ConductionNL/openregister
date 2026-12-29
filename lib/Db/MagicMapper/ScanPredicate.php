<?php

/**
 * ScanPredicate: one SQL predicate of a scan with its positional bindings.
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
 * One predicate a scan of a magic table applies, with the values for its `?` placeholders.
 *
 * Shared by the native aggregation and the query plan executor, so both
 * render the same access rules (REQ-SEA-003, REQ-SAC-001).
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanPredicate {

	/**
	 * Build a predicate.
	 *
	 * @param string             $sql      The predicate, without a leading AND
	 * @param array<int, string> $bindings The values for its placeholders, in order
	 */
	public function __construct(
		public readonly string $sql,
		public readonly array $bindings = [],
	) {
	}//end __construct()
}//end class
