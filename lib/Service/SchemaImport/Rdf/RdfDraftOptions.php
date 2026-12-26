<?php

/**
 * OpenRegister Schema Import — options of the RDF draft: shapes preferred, and a separate shapes graph.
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
 * The provider settings that steer RdfClassDraft: `preferShapes` (default true), the parsed
 * `shapesUrl` document when the provider names one, `labelLanguages` (default nl, en),
 * `includeAncestors` (default off) and the vocabulary `profiles`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDraftOptions {

	/**
	 * Whether a SHACL shape wins over the RDFS reading.
	 *
	 * @var boolean
	 */
	public readonly bool $preferShapes;

	/**
	 * The shapes graph, null to look in the document itself.
	 *
	 * @var Graph|null
	 */
	public readonly ?Graph $shapes;

	/**
	 * Whether the RDFS reading takes the properties of the class's ancestors too.
	 *
	 * @var boolean
	 */
	public readonly bool $includeAncestors;

	/**
	 * Whether a property that is not an owl:FunctionalProperty becomes an array.
	 *
	 * @var boolean
	 */
	public readonly bool $arraysWhenUnbounded;

	/**
	 * Titles and descriptions in the provider's language order.
	 *
	 * @var RdfLabels
	 */
	public readonly RdfLabels $labels;

	/**
	 * Vocabulary profiles run on the RDFS draft, in order (the MIM profile of L3, for one).
	 *
	 * @var array<int, RdfDraftProfile>
	 */
	public readonly array $profiles;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: preferShapes, shapes, labelLanguages, includeAncestors, arraysWhenUnbounded, profiles.
	 */
	public function __construct(array $record=[]) {
		$this->preferShapes = ($record['preferShapes'] ?? true) !== false;
		$this->shapes       = $record['shapes'] ?? null;
		$this->includeAncestors = ($record['includeAncestors'] ?? false) === true;
		$this->arraysWhenUnbounded = ($record['arraysWhenUnbounded'] ?? false) === true;
		$this->labels       = new RdfLabels(languages: $record['labelLanguages'] ?? ['nl', 'en']);
		$this->profiles     = array_values(
			array_filter(
				(array) ($record['profiles'] ?? []),
				static fn (mixed $profile): bool => $profile instanceof RdfDraftProfile
			)
		);
	}//end __construct()

	/**
	 * The cardinality the RDFS path applies.
	 *
	 * @return string RdfsClassMapper::CARDINALITY_MANY when arraysWhenUnbounded is on, else CARDINALITY_SINGLE.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function cardinality(): string {
		if ($this->arraysWhenUnbounded === true) {
			return RdfsClassMapper::CARDINALITY_MANY;
		}

		return RdfsClassMapper::CARDINALITY_SINGLE;
	}//end cardinality()

}//end class
