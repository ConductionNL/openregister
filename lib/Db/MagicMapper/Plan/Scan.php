<?php

/**
 * OpenRegister Scan
 *
 * A leaf that reads the objects of one schema in one register.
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
 * A leaf that reads the objects of one schema in one register.
 *
 * The access rules are not part of the node: the executor adds the row
 * predicate, the organisation boundary, the `_deleted` filter and the
 * caller's visible columns to every scan it compiles, so a plan cannot leave
 * them out (REQ-SAC-001). A condition on one scan is a Filter node over
 * it; the compiler places it inside the scan.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Scan implements PlanNode {

	/**
	 * The register slug, uuid or id.
	 *
	 * @var string
	 */
	public readonly string $register;

	/**
	 * The schema slug, uuid or id.
	 *
	 * @var string
	 */
	public readonly string $schema;

	/**
	 * Build a scan.
	 *
	 * @param ScanTarget $target The register and schema to read.
	 * @param string     $alias  The name the rest of the plan uses for this scan.
	 *
	 * @throws InvalidPlan When the alias is empty.
	 */
	public function __construct(
		public readonly ScanTarget $target,
		public readonly string $alias,
	) {
		if ($alias === '') {
			throw new InvalidPlan('A scan needs an alias');
		}

		$this->register = $target->register;
		$this->schema   = $target->schema;
	}//end __construct()

	/**
	 * A scan has no plans under it.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	#[\Override]
	public function children(): array {
		return [];
	}//end children()
}//end class
