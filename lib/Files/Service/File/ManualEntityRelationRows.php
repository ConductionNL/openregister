<?php

/**
 * OpenRegister ManualEntityRelationRows.
 *
 * Inserts the relation rows of one manual-entity call: one per match position
 * that has none yet, with the capacity suggested for a marked person.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DateTime;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;

/**
 * The relation rows of a manual-entity call, split from ManualEntityService.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityRelationRows {

	/**
	 * The fixed columns of an operator-marked relation row, in insert order.
	 */
	private const MANUAL_RELATION_FLAGS = [
		'detectionMethod' => DetectionMethod::MANUAL,
		'role' => 'anonymisable',
		'confidence' => 1.0,
		'anonymized' => false,
		'skipAnonymization' => false,
	];

	/**
	 * Constructor.
	 *
	 * @param EntityRelationMapperInterface $entityRelationMapper The relation rows.
	 * @param PersonCapacity|null           $personCapacity       The capacity suggestion for a marked person (REQ-DKP-001).
	 */
	public function __construct(
		private readonly EntityRelationMapperInterface $entityRelationMapper,
		private readonly ?PersonCapacity $personCapacity,
	) {
	}//end __construct()

	/**
	 * For each match position, insert a new relation row unless one
	 * already exists at exactly that position.
	 *
	 * @param EntityPlacement $placement Target file and the catalogue entry the relations point to.
	 * @param array<int, array{chunkId: int, positionStart: int, positionEnd: int, context: string}> $matches Output of `ChunkTextMatcher::match`.
	 *
	 * @return array{0: EntityRelation[], 1: int} Tuple of (insertedRelations, matchesSkipped).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function insertForMatches(EntityPlacement $placement, array $matches): array {
		$rowsToInsert = [];
		foreach ($matches as $match) {
			$row = $this->newRelationRow(placement: $placement, match: $match);
			if ($row !== null) {
				$rowsToInsert[] = $row;
			}
		}

		$rowsToInsert = $this->withCapacitySuggestions(placement: $placement, rows: $rowsToInsert);
		$inserted     = $this->entityRelationMapper->insertBatch(rows: $rowsToInsert);
		return [$inserted, count($matches) - count($rowsToInsert)];
	}//end insertForMatches()

	/**
	 * The rows with the capacity suggested for a marked person added, each from its own context.
	 *
	 * Rows for any other entity type come back unchanged.
	 *
	 * @param EntityPlacement            $placement The file and the catalogue entry the rows point to.
	 * @param array<int, array<string, mixed>> $rows      The relation rows to insert, each with its `context`.
	 *
	 * @return array<int, array<string, mixed>> The rows to insert.
	 */
	private function withCapacitySuggestions(EntityPlacement $placement, array $rows): array {
		$suggest = $this->capacitySuggester(entity: $placement->entity);
		if ($suggest === null) {
			return $rows;
		}

		$value = (string) $placement->entity->getValue();
		return array_map(
			static fn (array $row): array => $row + $suggest($value, (string) $row['context']),
			$rows
		);
	}//end withCapacitySuggestions()

	/**
	 * The relation row for one match, or null when a relation already exists at that position.
	 *
	 * The caller adds the capacity suggestion for a marked person.
	 *
	 * @param EntityPlacement $placement Target file and the catalogue entry the relation points to.
	 * @param array{chunkId: int, positionStart: int, positionEnd: int, context: string} $match One matcher result.
	 *
	 * @return array<string, mixed>|null The row to insert, or null to skip the match.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function newRelationRow(EntityPlacement $placement, array $match): array|null {
		$mention = EntityMention::atMatch(entityId: $placement->entityId(), match: $match);
		if ($this->entityRelationMapper->existsForFileAtPosition(fileId: $placement->fileId, mention: $mention) === true) {
			return null;
		}

		return self::manualRelationRow(placement: $placement, match: $match);
	}//end newRelationRow()

	/**
	 * The relation row an operator-marked match is inserted as.
	 *
	 * @param EntityPlacement $placement Target file and the catalogue entry the relation points to.
	 * @param array{chunkId: int, positionStart: int, positionEnd: int, context: string} $match One matcher result.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function manualRelationRow(EntityPlacement $placement, array $match): array {
		$mention  = EntityMention::atMatch(entityId: $placement->entityId(), match: $match);
		$position = [
			'entityId' => $mention->entityId,
			'fileId' => $placement->fileId,
			'chunkId' => $mention->chunkId,
			'positionStart' => $mention->positionStart,
			'positionEnd' => $mention->positionEnd,
			'context' => $match['context'],
		];

		return $position + self::MANUAL_RELATION_FLAGS + ['createdAt' => new DateTime()];

	}//end manualRelationRow()

	/**
	 * The capacity suggester for a marked PERSON, as detection gives one (REQ-DKP-001); null for any other type.
	 *
	 * @param GdprEntity $entity The marked entity.
	 *
	 * @return callable|null The suggester, or null.
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-suggestion-is-confirmed-by-a-person-and-the-applied-capacity-is-recorded-req-dkp-002
	 */
	private function capacitySuggester(GdprEntity $entity): ?callable {
		if ($this->personCapacity === null || $entity->getType() !== EntityVocabulary::ENTITY_TYPE_PERSON) {
			return null;
		}

		return $this->personCapacity->forBatch();
	}//end capacitySuggester()
}//end class
