<?php

/**
 * RelationWriter
 *
 * Builds the relation of a detected entity and stores it once per position.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\EntityMention;

/**
 * Builds and stores the relations of detected entities.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class RelationWriter {

	/**
	 * Constructor.
	 *
	 * @param EntityRecognitionStores $stores The chunk, entity and relation stores.
	 * @param RelationSource          $source Sets where a relation's chunk came from.
	 */
	public function __construct(
		private readonly EntityRecognitionStores $stores,
		private readonly RelationSource $source,
	) {
	}//end __construct()

	/**
	 * What the result names of a stored detection: its type, value and confidence.
	 *
	 * @param array $detected The detection.
	 *
	 * @return array{type: mixed, value: mixed, confidence: mixed} The summary.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public static function summaryOf(array $detected): array {
		return [
			'type' => $detected['type'],
			'value' => $detected['value'],
			'confidence' => $detected['confidence'],
		];
	}//end summaryOf()

	/**
	 * Store a relation with the source and archive member of the chunk it was found in.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param Chunk          $chunk    The chunk.
	 *
	 * @return void
	 *
	 * @throws Exception When the relation cannot be stored.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function store(EntityRelation $relation, Chunk $chunk): void {
		$this->source->mark(relation: $relation, chunk: $chunk);
		$this->insertUnlessStored(relation: $relation);
	}//end store()

	/**
	 * A new relation to an entity at the place, and with the confidence, of a detection.
	 *
	 * @param GdprEntity $entity   The entity found.
	 * @param array      $detected The detection: its position and confidence.
	 *
	 * @return EntityRelation The relation, not yet linked to a chunk.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function build(GdprEntity $entity, array $detected): EntityRelation {
		$relation = new EntityRelation();
		$relation->setEntityId($entity->getId());
		$relation->setPositionStart($detected['position_start']);
		$relation->setPositionEnd($detected['position_end']);
		$relation->setConfidence($detected['confidence']);

		return $relation;
	}//end build()

	/**
	 * Insert a relation unless the same finding is already stored at the same place.
	 *
	 * A re-extract carries the existing relations onto the new chunks
	 * (ChunkRelationCarryOver): the same finding at the same place is not
	 * stored a second time.
	 *
	 * @param EntityRelation $relation The relation.
	 *
	 * @return void
	 *
	 * @throws Exception When the relation cannot be stored.
	 */
	private function insertUnlessStored(EntityRelation $relation): void {
		if ($this->alreadyStored(relation: $relation) === false) {
			$this->stores->entityRelationMapper->insert($relation);
		}
	}//end insertUnlessStored()

	/**
	 * The method a relation records: a pattern's own `pattern:<slug>`, else the run's method.
	 *
	 * @param array<string, mixed> $detected The detection.
	 * @param string               $method   The run's detection method.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public static function methodOf(array $detected, string $method): string {
		$own = ($detected['detectionMethod'] ?? null);
		if (is_string($own) === true && $own !== '') {
			return $own;
		}

		return $method;
	}//end methodOf()

	/**
	 * Whether this finding is already stored on the file at this chunk and position.
	 *
	 * @param EntityRelation $relation The relation about to be stored.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	private function alreadyStored(EntityRelation $relation): bool {
		$fileId = $relation->getFileId();
		if ($fileId === null) {
			return false;
		}

		return $this->stores->entityRelationMapper->existsForFileAtPosition(
			fileId: (int) $fileId,
			mention: new EntityMention(
				entityId: (int) $relation->getEntityId(),
				chunkId: (int) $relation->getChunkId(),
				positionStart: (int) $relation->getPositionStart(),
				positionEnd: (int) $relation->getPositionEnd()
			)
		);
	}//end alreadyStored()

}//end class
