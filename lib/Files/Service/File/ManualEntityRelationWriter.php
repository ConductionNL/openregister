<?php

/**
 * The catalogue and relation writes of the manual-entity flow.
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

use DateTime;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use Symfony\Component\Uid\Uuid;

/**
 * Looks up or creates the catalogue entry and inserts one relation per new occurrence.
 *
 * An occurrence already recorded at the same position is skipped, so a
 * repeated call is idempotent. A person gets the capacity suggestion when
 * that service is wired.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityRelationWriter {
	/**
	 * The flags every manual relation carries.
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
	 * @param ManualEntityCatalogue $catalogue The entity and relation mappers.
	 * @param ManualEntityContext   $context   The person-capacity suggester.
	 */
	public function __construct(
		private readonly ManualEntityCatalogue $catalogue,
		private readonly ManualEntityContext $context,
	) {
	}//end __construct()

	/**
	 * Write the entity and its relations for the matches.
	 *
	 * @param ManualEntityRequest              $request      The value, type and file.
	 * @param list<array<string, mixed>>       $matches      The occurrences found.
	 * @param string|null                      $organisation The organisation the entity belongs to.
	 *
	 * @return ManualEntityResult The entity, whether it is new, the relations inserted and the matches skipped.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function write(ManualEntityRequest $request, array $matches, ?string $organisation): ManualEntityResult {
		[$entity, $entityWasNew] = $this->lookupOrCreateEntity(request: $request, organisation: $organisation);
		$placement = new EntityPlacement(fileId: $request->fileId, entity: $entity);
		[$insertedRelations, $matchesSkipped] = $this->createRelationsForMatches(placement: $placement, matches: $matches);

		return new ManualEntityResult(
			entity: $entity,
			entityWasNew: $entityWasNew,
			relations: $insertedRelations,
			matchesSkipped: $matchesSkipped
		);
	}//end write()

	/**
	 * The catalogue entry for (value, type) in the organisation, created when absent.
	 *
	 * @param ManualEntityRequest $request      The value and type.
	 * @param string|null         $organisation The organisation.
	 *
	 * @return array{0: GdprEntity, 1: bool} The entity and whether it was created.
	 */
	private function lookupOrCreateEntity(ManualEntityRequest $request, ?string $organisation): array {
		$existing = $this->catalogue->gdprEntityMapper->findOneInOrganisation(
			value: $request->value,
			type: $request->type,
			organisation: $organisation
		);
		if ($existing !== null) {
			return [$existing, false];
		}

		$entity = $this->catalogue->gdprEntityMapper->insert(
			self::newEntity(value: $request->value, type: $request->type, organisation: $organisation)
		);

		return [$entity, true];
	}//end lookupOrCreateEntity()

	/**
	 * A new catalogue entry, its category derived from the type.
	 *
	 * @param string      $value        The value.
	 * @param string      $type         The entity type.
	 * @param string|null $organisation The organisation.
	 *
	 * @return GdprEntity The unsaved entity.
	 */
	private static function newEntity(string $value, string $type, ?string $organisation): GdprEntity {
		$now    = new DateTime();
		$entity = new GdprEntity();
		$entity->setUuid(Uuid::v4()->toRfc4122());
		$entity->setOrganisation($organisation);
		$entity->setValue($value);
		$entity->setType($type);
		$entity->setCategory(EntityCategory::forType(type: $type));
		$entity->setDetectedAt($now);
		$entity->setUpdatedAt($now);

		return $entity;
	}//end newEntity()

	/**
	 * Insert a relation for every match not already recorded.
	 *
	 * @param EntityPlacement            $placement The file and the entity.
	 * @param list<array<string, mixed>> $matches   The occurrences.
	 *
	 * @return array{0: array<int, mixed>, 1: int} The inserted relations and how many matches were skipped.
	 */
	private function createRelationsForMatches(EntityPlacement $placement, array $matches): array {
		$rowsToInsert = [];
		$suggest      = $this->capacitySuggester(entity: $placement->entity);
		foreach ($matches as $match) {
			$row = $this->newRelationRow(placement: $placement, match: $match, suggest: $suggest);
			if ($row !== null) {
				$rowsToInsert[] = $row;
			}
		}

		$inserted = $this->catalogue->entityRelationMapper->insertBatch(rows: $rowsToInsert);

		return [$inserted, count($matches) - count($rowsToInsert)];
	}//end createRelationsForMatches()

	/**
	 * The row for one match, or null when the position is already recorded.
	 *
	 * @param EntityPlacement      $placement The file and the entity.
	 * @param array<string, mixed> $match     The occurrence.
	 * @param callable|null        $suggest   The capacity suggester, if any.
	 *
	 * @return array<string, mixed>|null The row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityMention is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function newRelationRow(EntityPlacement $placement, array $match, callable|null $suggest): array|null {
		$mention = EntityMention::atMatch(entityId: $placement->entityId(), match: $match);
		if ($this->catalogue->entityRelationMapper->existsForFileAtPosition(fileId: $placement->fileId, mention: $mention) === true) {
			return null;
		}

		$position = [
			'entityId' => $mention->entityId,
			'fileId' => $placement->fileId,
			'chunkId' => $mention->chunkId,
			'positionStart' => $mention->positionStart,
			'positionEnd' => $mention->positionEnd,
			'context' => $match['context'],
		];
		$row      = $position + self::MANUAL_RELATION_FLAGS + ['createdAt' => new DateTime()];
		if ($suggest !== null) {
			$row += $suggest((string) $placement->entity->getValue(), (string) $match['context']);
		}

		return $row;
	}//end newRelationRow()

	/**
	 * The capacity suggester for a person entity, when the service is wired.
	 *
	 * @param GdprEntity $entity The entity.
	 *
	 * @return callable|null The suggester.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-2.3
	 */
	private function capacitySuggester(GdprEntity $entity): ?callable {
		if ($this->context->personCapacity === null || $entity->getType() !== EntityVocabulary::ENTITY_TYPE_PERSON) {
			return null;
		}

		return $this->context->personCapacity->forBatch();
	}//end capacitySuggester()
}//end class
