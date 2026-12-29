<?php

/**
 * OpenRegister ManualEntityRelationRows.
 *
 * Writes one relation row per occurrence of a manual entity in a file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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

use OCA\OpenRegister\Exception\ChunkMatcherException;

use DateTime;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;

/**
 * The relation rows of a manual entity: one per match, skipping positions that already have one.
 */
final class ManualEntityRelationRows {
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
	 * @param EntityRelationMapperInterface $entityRelationMapper The relation mapper.
	 * @param PersonCapacity|null           $personCapacity       The capacity suggestion for a marked person.
	 */
	public function __construct(
		private readonly EntityRelationMapperInterface $entityRelationMapper,
		private readonly ?PersonCapacity $personCapacity=null,
	) {
	}//end __construct()

	/**
	 * Insert a relation row for every match that has none at its position yet.
	 *
	 * @param EntityPlacement $placement The file and the entity.
	 * @param array           $matches   The matches in the file's chunks.
	 *
	 * @return array{0: array, 1: int} The inserted relations, and how many matches were skipped.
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
	 * The rows with a capacity suggestion added, when the entity is a person and suggestions are wired.
	 *
	 * @param EntityPlacement $placement The file and the entity.
	 * @param array           $rows      The rows to insert.
	 *
	 * @return array The rows.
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
	 * The row for one match, or null when a relation already exists at its position.
	 *
	 * @param EntityPlacement $placement The file and the entity.
	 * @param array           $match     One match.
	 *
	 * @return array|null The row.
	 */
	private function newRelationRow(EntityPlacement $placement, array $match): array|null {
		$mention = self::mention(placement: $placement, match: $match);
		if ($this->entityRelationMapper->existsForFileAtPosition(fileId: $placement->fileId, mention: $mention) === true) {
			return null;
		}

		return self::manualRelationRow(placement: $placement, match: $match);
	}//end newRelationRow()

	/**
	 * The insert row of an operator-marked relation.
	 *
	 * @param EntityPlacement $placement The file and the entity.
	 * @param array           $match     One match.
	 *
	 * @return array The row.
	 */
	private static function manualRelationRow(EntityPlacement $placement, array $match): array {
		$mention  = self::mention(placement: $placement, match: $match);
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
	 * The mention of the entity at one match.
	 *
	 * @param EntityPlacement $placement The file and the entity.
	 * @param array           $match     One match: its chunk and positions.
	 *
	 * @return EntityMention The mention.
	 */
	private static function mention(EntityPlacement $placement, array $match): EntityMention {
		return new EntityMention(
			entityId: $placement->entityId(),
			chunkId: $match['chunkId'],
			positionStart: $match['positionStart'],
			positionEnd: $match['positionEnd']
		);
	}//end mention()

	/**
	 * The capacity suggester for a person entity, or null.
	 *
	 * @param GdprEntity $entity The entity.
	 *
	 * @return callable|null The suggester.
	 */
	private function capacitySuggester(GdprEntity $entity): ?callable {
		if ($this->personCapacity === null || $entity->getType() !== EntityVocabulary::ENTITY_TYPE_PERSON) {
			return null;
		}

		return $this->personCapacity->forBatch();
	}//end capacitySuggester()
}//end class
