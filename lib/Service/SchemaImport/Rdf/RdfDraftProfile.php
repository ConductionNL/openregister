<?php

/**
 * OpenRegister Schema Import — a vocabulary profile that refines an RDFS draft.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use EasyRdf\Graph;

/**
 * A profile reads vocabulary-specific predicates the plain RDFS path does not know, such as the
 * MIM `mim:kardinaliteit` and `mim:Relatiesoort` of the GGM Turtle files (L3), and returns the
 * draft with its findings added. It runs on the RDFS draft only: a SHACL shape, when present and
 * preferred, wins over every profile.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
interface RdfDraftProfile {

	/**
	 * The draft refined by this profile.
	 *
	 * @param Graph                $graph    The vocabulary graph.
	 * @param string               $classIri The class IRI.
	 * @param array<string, mixed> $draft    The RDFS draft (properties, required, parents, warnings).
	 *
	 * @return array<string, mixed> The refined draft.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function apply(Graph $graph, string $classIri, array $draft): array;

}//end interface
