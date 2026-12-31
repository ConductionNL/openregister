<?php

/**
 * OpenRegister object relations recorder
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Service\Relation\ExternalLink;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ProseMention;
use OCA\OpenRegister\Service\Relation\RelationEndpoint;
use OCA\OpenRegister\Service\Relation\RelationTypeResolverInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Renders the relation rows of the object relations routes and writes an external link, after
 * the route has read and authorised the object they hang off.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsRecorder {
	/**
	 * Constructor.
	 *
	 * @param ObjectRelationServiceInterface $relations The relation row service.
	 * @param ObjectRelationsRequest         $params    The request parameters the routes read.
	 */
	public function __construct(
		private readonly ObjectRelationServiceInterface $relations,
		private readonly ObjectRelationsRequest $params,
	) {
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
		return $this->relations->render(
			row: $row,
			direction: RelationTypeResolverInterface::DIRECTION_OUTGOING,
			language: $this->params->language()
		);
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
		try {
			$row = $this->externalLink(object: $object, url: $url);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 422);
		}

		return new JSONResponse(data: $this->renderOutgoing(row: $row), statusCode: 201);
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
		foreach ($this->relations->relationsFor(objectUuid: $objectUuid) as $row) {
			if (($row['uuid'] ?? null) === $relationId) {
				return true;
			}
		}

		return false;
	}//end ownsRelation()

	/**
	 * Store the relation row that points an object at an external address.
	 *
	 * @param ObjectEntity $object The object the row hangs off.
	 * @param string       $url    The address.
	 *
	 * @return ObjectRelation The stored row.
	 */
	private function externalLink(ObjectEntity $object, string $url): ObjectRelation {
		return $this->relations->addExternalLink(
			source: $this->endpoint(object: $object),
			link: new ExternalLink(
				url: $url,
				title: $this->params->stringParam(name: 'title'),
				relationType: $this->params->stringParam(name: 'type'),
				label: $this->params->stringParam(name: 'label')
			)
		);
	}//end externalLink()

	/**
	 * The mention a prose reference records: the object the text lives on and the object it names.
	 *
	 * @param ProseReference $reference The reference: where it is written, what it names, its anchor.
	 *
	 * @return ProseMention The mention.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function proseMention(ProseReference $reference): ProseMention {
		return new ProseMention(
			source: $this->endpoint(object: $reference->source),
			target: $this->endpoint(object: $reference->far),
			anchor: $reference->anchor,
			relationType: $this->params->stringParam(name: 'type')
		);
	}//end proseMention()

	/**
	 * The relation endpoint an object is.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return RelationEndpoint The endpoint.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function endpoint(ObjectEntity $object): RelationEndpoint {
		return new RelationEndpoint(
			uuid: (string)$object->getUuid(),
			register: $this->params->idOf(reference: $object->getRegister()),
			schema: $this->params->idOf(reference: $object->getSchema())
		);
	}//end endpoint()
}//end class
