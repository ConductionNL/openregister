<?php

/**
 * OpenRegister object relations recordings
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
use OCP\AppFramework\Http\JSONResponse;

/**
 * What the object relations routes write: external links, prose references and derived objects,
 * each recorded as relation rows and answered, after the route has authorised the object.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsRecordings {
	/**
	 * Renders rows and writes external links.
	 *
	 * @var ObjectRelationsRecorder
	 */
	private readonly ObjectRelationsRecorder $recorder;

	/**
	 * Records provenance rows and answers the routes that wrote them.
	 *
	 * @var ObjectRelationsProvenance
	 */
	private readonly ObjectRelationsProvenance $provenance;

	/**
	 * Creates a derived object.
	 *
	 * @var ObjectRelationsDeriver
	 */
	private readonly ObjectRelationsDeriver $deriver;

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationsGraph   $graph  The relation services.
	 * @param ObjectRelationsRequest $params The request parameters the routes read.
	 */
	public function __construct(ObjectRelationsGraph $graph, ObjectRelationsRequest $params) {
		$this->recorder   = new ObjectRelationsRecorder(relations: $graph->relations, params: $params);
		$this->provenance = new ObjectRelationsProvenance(relations: $graph->relations, recorder: $this->recorder);
		$this->deriver    = new ObjectRelationsDeriver(graph: $graph, params: $params);
	}//end __construct()

	/**
	 * One relation row as the API answers it, seen from the object it hangs off.
	 *
	 * @param ObjectRelation $row The row.
	 *
	 * @return array<string, mixed> The rendered row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function renderOutgoing(ObjectRelation $row): array {
		return $this->recorder->renderOutgoing(row: $row);
	}//end renderOutgoing()

	/**
	 * Point an object at an external address and answer with the stored row, or the refusal.
	 *
	 * @param ObjectEntity $object The object the row hangs off.
	 * @param string       $url    The address.
	 *
	 * @return JSONResponse The 201 answer with the row, or the 422 refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function addExternalLink(ObjectEntity $object, string $url): JSONResponse {
		return $this->recorder->addExternalLink(object: $object, url: $url);
	}//end addExternalLink()

	/**
	 * Whether a relation row hangs off the object: a row uuid is not a capability.
	 *
	 * @param string $objectUuid The object's uuid.
	 * @param string $relationId The row's uuid.
	 *
	 * @return bool True when the object has that row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function ownsRelation(string $objectUuid, string $relationId): bool {
		return $this->recorder->ownsRelation(objectUuid: $objectUuid, relationId: $relationId);
	}//end ownsRelation()

	/**
	 * Record a reference made from prose and answer with the rows it wrote.
	 *
	 * @param ProseReference $reference The reference: where it is written, what it names, its anchor.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function proseAnswer(ProseReference $reference): JSONResponse {
		return $this->provenance->proseAnswer(reference: $reference);
	}//end proseAnswer()

	/**
	 * Create the derived object, record where it came from and answer.
	 *
	 * @param ObjectDerivation     $derivation The object it comes out of, already read under the caller's RBAC, and where the new one goes.
	 * @param array<string, mixed> $data       The body the new object starts from.
	 *
	 * @return JSONResponse The created object and the relation row, or the refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function derive(ObjectDerivation $derivation, array $data): JSONResponse {
		return $this->provenance->derivedAnswer(
			derivation: $derivation,
			derived: $this->deriver->derive(derivation: $derivation, data: $data)
		);
	}//end derive()
}//end class
