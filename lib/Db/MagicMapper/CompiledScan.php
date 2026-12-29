<?php

/**
 * CompiledScan: one plan scan as a derived table, with its bindings.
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
 * One plan scan compiled to SQL: a derived table with its alias, and the values of its `?` placeholders.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class CompiledScan {

	/**
	 * Hold a compiled scan.
	 *
	 * @param string            $sql      `(SELECT * FROM <table> WHERE <rules>) AS <alias>`
	 * @param array<int, mixed> $bindings The values for its placeholders, in order
	 */
	public function __construct(
		public readonly string $sql,
		public readonly array $bindings = [],
	) {
	}//end __construct()
}//end class
