<?php

/**
 * OpenRegister object relations provenance
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Service\Relation\Derivation;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ProvenanceLink;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Records the rows that say where an object or a piece of text came from, and answers the routes that wrote them.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsProvenance {
	/**
	 * Constructor.
	 *
	 * @param ObjectRelationServiceInterface $relations The relation row service.
	 * @param ObjectRelationsRecorder        $recorder  Renders rows and builds their endpoints.
	 */
	public function __construct(
		private readonly ObjectRelationServiceInterface $relations,
		private readonly ObjectRelationsRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * Record a reference made from prose and answer with the rows it wrote.
	 *
	 * @param ProseReference $reference The reference: where it is written, what it names, its anchor.
	 *
	 * @return JSONResponse The answer; 200 when the mention was already there, 201 otherwise.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function proseAnswer(ProseReference $reference): JSONResponse {
		$rows = $this->relations->recordProseReference(mention: $this->recorder->proseMention(reference: $reference));

		$rendered = [];
		foreach ($rows as $row) {
			$rendered[] = $this->recorder->renderOutgoing(row: $row);
		}

		// 200 rather than 201 when the mention was already there: saving the
		// same text twice writes nothing, and answering 201 would tell the
		// caller a row was created when none was.
		$status = 201;
		if ($rendered === []) {
			$status = 200;
		}

		return new JSONResponse(
			data: ['results' => $rendered, 'total' => count($rendered)],
			statusCode: $status
		);
	}//end proseAnswer()

	/**
	 * Answer a derive: the refusal, or the created object with the row that records where it came from.
	 *
	 * @param ObjectDerivation $derivation The object it comes out of and where the new one goes.
	 * @param array{created: ObjectEntity, inherited: array, link: array}|string $derived The created object, what it inherited and
	 *   the link to record, or why the save refused it.
	 *
	 * @return JSONResponse The 201 answer, or the 422 refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function derivedAnswer(ObjectDerivation $derivation, array|string $derived): JSONResponse {
		if (is_string($derived) === true) {
			return new JSONResponse(data: ['error' => $derived], statusCode: 422);
		}

		$lineage = new DerivedLineage(source: $derivation->source, created: $derived['created'], inherited: $derived['inherited']);
		$row     = $this->recordProvenance(lineage: $lineage, link: $derived['link']);

		return new JSONResponse(
			data: ['object' => $derived['created']->jsonSerialize(), 'relation' => $this->recorder->renderOutgoing(row: $row)],
			statusCode: 201
		);
	}//end derivedAnswer()

	/**
	 * Record where a newly created object came from: one row, not two.
	 *
	 * A derive that inherited something is a derivation; one that only names
	 * where it came from is a split. Both carry the entry, because a
	 * derivation and a split are the same act seen twice and a sub-case
	 * started from a timeline entry is both.
	 *
	 * @param DerivedLineage       $lineage The object it came out of, the new object and what that inherited.
	 * @param array<string, mixed> $link    The link: the entry it came out of and the vocabulary key naming it.
	 *
	 * @return ObjectRelation The provenance row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function recordProvenance(DerivedLineage $lineage, array $link): ObjectRelation {
		$provenance = new ProvenanceLink(entry: $link['entry'], relationType: $link['type']);
		if ($lineage->inherited !== []) {
			return $this->relations->recordDerived(
				derivation: new Derivation(parent: $lineage->source, child: $lineage->created, link: $provenance, inherited: $lineage->inherited)
			);
		}

		return $this->relations->recordSplit(source: $lineage->source, created: $lineage->created, link: $provenance);
	}//end recordProvenance()
}//end class
