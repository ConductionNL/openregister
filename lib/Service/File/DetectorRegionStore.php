<?php

/**
 * Stores a detector region as a GDPR entity and relation, once per file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTime;
use Closure;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCP\AppFramework\Db\Entity;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use Symfony\Component\Uid\UuidV4;


/**
 * Stores what a region detector found as a GdprEntity and an EntityRelation with page and box.
 *
 * Split out of ImageRedactionService so that class stays under the coupling bound.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class DetectorRegionStore {

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionRecords $records     The relations, entities and the entity organisation resolver.
	 * @param Closure               $newRelation Makes a new, empty relation row (an EntityRelation). Given by the caller so
	 *                                           this Files class does not name the Core row type.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionRecords $records,
		private readonly Closure $newRelation,
	) {
	}//end __construct()

	/**
	 * Store a detector's region as an EntityRelation, once per file.
	 *
	 * The entity belongs to the organisation the file's chunks resolve to.
	 *
	 * @param ImageRegion                                                       $region The region.
	 * @param array{fileId: int, chunkId: int, sourceOrganisation: string|null} $target The file, its OCR chunk and its chunks' organisation.
	 *
	 * @return ImageRegion The region with its relation.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function storeDetectorRegion(ImageRegion $region, array $target): ImageRegion {
		$organisation = $this->regionOrganisation(sourceOrganisation: $target['sourceOrganisation']);
		$entity       = $this->regionEntity(region: $region, organisation: $organisation);
		foreach ($this->records->relations->findByEntityId((int)$entity->getId()) as $existing) {
			if ($existing->getFileId() === $target['fileId']) {
				return $region->withRelation(relationId: (int)$existing->getId());
			}
		}

		$relation = $this->regionRelation(region: $region);
		$relation->setEntityId((int)$entity->getId());
		$relation->setChunkId($target['chunkId']);
		$relation->setFileId($target['fileId']);
		$stored = $this->records->relations->insert($relation);

		return $region->withRelation(relationId: (int)$stored->getId());
	}//end storeDetectorRegion()

	/**
	 * The organisation a detector's new entity belongs to: the resolver's answer, else the chunks' own.
	 *
	 * @param string|null $sourceOrganisation The organisation of the file's chunks.
	 *
	 * @return string|null
	 */
	private function regionOrganisation(?string $sourceOrganisation): ?string {
		return $this->records->bookkeeping?->entityOrganisation?->forSource(sourceOrganisation: $sourceOrganisation) ?? $sourceOrganisation;
	}//end regionOrganisation()

	/**
	 * A new relation carrying a detector region's place, confidence and source.
	 *
	 * @param ImageRegion $region The region.
	 *
	 * @return Entity&EntityRelationInterface The relation, without entity, chunk or file yet.
	 */
	private function regionRelation(ImageRegion $region): Entity&EntityRelationInterface {
		// The factory makes an EntityRelation, which is both.
		$relation = ($this->newRelation)();
		$relation->setPositionStart(0);
		$relation->setPositionEnd(0);
		$relation->setConfidence($region->confidence);
		$relation->setDetectionMethod(mb_substr($region->source, 0, 50));
		$relation->setPage($region->page);
		$relation->setBox($region->box);
		$relation->setCreatedAt(new DateTime());

		return $relation;
	}//end regionRelation()

	/**
	 * The entity a detector region stands for: its type at its place.
	 *
	 * @param ImageRegion $region       The region.
	 * @param string|null $organisation The organisation the file belongs to; looked up and stamped within it.
	 *
	 * @return GdprEntity The entity.
	 *
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private function regionEntity(ImageRegion $region, ?string $organisation=null): GdprEntity {
		$value    = $this->regionValue(region: $region);
		$existing = $this->records->entities->findOneInOrganisation($value, $region->entityType, $organisation);
		if ($existing !== null) {
			return $existing;
		}

		return $this->insertRegionEntity(region: $region, organisation: $organisation);
	}//end regionEntity()

	/**
	 * Store a new entity for a detector region, stamped with the organisation.
	 *
	 * @param ImageRegion $region       The region.
	 * @param string|null $organisation The organisation the file belongs to.
	 *
	 * @return GdprEntity The stored entity.
	 */
	private function insertRegionEntity(ImageRegion $region, ?string $organisation): GdprEntity {
		$entity = new GdprEntity();
		$entity->setUuid((string) new UuidV4());
		$entity->setOrganisation($organisation);
		$entity->setType($region->entityType);
		$entity->setValue($this->regionValue(region: $region));
		$entity->setCategory(EntityCategory::forType(type: $region->entityType));
		$entity->setDetectedAt(new DateTime());
		$entity->setUpdatedAt(new DateTime());

		return $this->records->entities->insert($entity);
	}//end insertRegionEntity()

	/**
	 * The value a detector region's entity is stored under: its type and place.
	 *
	 * @param ImageRegion $region The region.
	 *
	 * @return string The value.
	 */
	private function regionValue(ImageRegion $region): string {
		return sprintf(
			'%s region p%d %.4F,%.4F,%.4F,%.4F',
			$region->entityType,
			($region->page ?? 1),
			$region->box['x'],
			$region->box['y'],
			$region->box['w'],
			$region->box['h']
		);
	}//end regionValue()
}//end class
