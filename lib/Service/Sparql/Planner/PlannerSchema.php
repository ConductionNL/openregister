<?php

/**
 * OpenRegister PlannerSchema
 *
 * A schema the caller may read, with its caller-filtered predicate map.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Service\Sparql\SchemaRef;

/**
 * One schema in the caller's dataset: its table and the predicate map already filtered for the
 * caller (design section 4), so a hidden property has no predicate here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PlannerSchema {

	/**
	 * Create the entry.
	 *
	 * @param SchemaRef    $table      The register and schema.
	 * @param PredicateMap $predicates The caller's predicate map for it.
	 */
	public function __construct(
		public readonly SchemaRef $table,
		public readonly PredicateMap $predicates,
	) {
	}//end __construct()
}//end class
