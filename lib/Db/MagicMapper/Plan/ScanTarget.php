<?php

/**
 * OpenRegister ScanTarget
 *
 * The register and schema a scan reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * The register and schema a scan reads.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanTarget {

	/**
	 * Name the table a scan reads.
	 *
	 * @param string $register The register slug, uuid or id.
	 * @param string $schema   The schema slug, uuid or id.
	 *
	 * @throws InvalidPlan When the register or schema is empty.
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
	) {
		if ($register === '' || $schema === '') {
			throw new InvalidPlan('A scan needs a register and a schema');
		}
	}//end __construct()
}//end class
