<?php

/**
 * OpenRegister SchemaTarget
 *
 * A schema of a register as an update target.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\SchemaRef;

/**
 * A schema of a register as an update target: its type IRI and its node shape.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class SchemaTarget {

	/**
	 * Build the target.
	 *
	 * @param SchemaRef $table   The register and schema slugs.
	 * @param string    $typeIri The schema's `rdf:type` IRI.
	 * @param NodeShape $shape   Its predicates and properties.
	 */
	public function __construct(
		public readonly SchemaRef $table,
		public readonly string $typeIri,
		public readonly NodeShape $shape,
	) {
	}//end __construct()
}//end class
