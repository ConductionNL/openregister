<?php

/**
 * Keeps what image detection finds: detector regions as relations and entities, and the run log.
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
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCP\Files\File;
use Symfony\Component\Uid\UuidV4;
use Throwable;

/**
 * Stores a detector region once per file as an EntityRelation with page and box, reads the decided
 * regions back, and records each detection run. Split from ImageRedactionService.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class ImageRegionStore {

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionRecords $records Where findings are read from and kept: chunks, relations, entities, the run log.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionRecords $records,
	) {
	}//end __construct()

	/**
	 * Record a detection run on the anonymisation log.
	 *
	 * The row's steps carry `image-detection` with every detector's status and
	 * `objectDetection`, so a run where no detector looked at the image reads as
	 * `not-run`, never as clean. A file that could not be detected is a failed run
	 * with the reason.
	 *
	 * @param File           $file      The file that was detected.
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return ImageDetection The same outcome.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	public function recordRun(File $file, ImageDetection $detection): ImageDetection {
		if ($this->records->runs === null) {
			return $detection;
		}

		$run = $this->detectionLog(file: $file, detection: $detection);
		$run->setSteps((string)json_encode(['image-detection' => $this->detectionStep(detection: $detection)]));
		$run->setCreated(new DateTime());
		$this->records->runs->insert(entity: $run);

		return $detection;
	}//end recordRun()

	/**
	 * The log row of a detection run: a success, or a failure with the reason when the file was not detected.
	 *
	 * @param File           $file      The file that was detected.
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return AnonymisationLog The row, without steps or creation time yet.
	 */
	private function detectionLog(File $file, ImageDetection $detection): AnonymisationLog {
		$run = new AnonymisationLog();
		$run->setFileId((int)$file->getId());
		$run->setMimeType((string)$file->getMimeType());
		$run->setEngine('ImageDetection');
		$run->setStatus(AnonymisationLog::STATUS_SUCCESS);
		$run->setReplacements(0);
		if ($detection->detected === false) {
			$run->setStatus(AnonymisationLog::STATUS_FAILURE);
			$run->setReason($detection->reason);
		}

		return $run;
	}//end detectionLog()

	/**
	 * The `image-detection` step of a detection run: `skipped` when the file was not detected.
	 *
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return array<string, mixed> The step.
	 */
	private function detectionStep(ImageDetection $detection): array {
		$outcome = $detection->toArray();

		$step    = [
			'outcome' => 'ran',
			'objectDetection' => $outcome['objectDetection'],
			'objectDetectionReason' => $outcome['objectDetectionReason'],
			'detectors' => $outcome['detectors'],
			'checkedClasses' => $outcome['checkedClasses'],
			'regions' => count($outcome['regions']),
		];
		if ($detection->detected === false) {
			$step['outcome'] = 'skipped';
		}

		return $step;
	}//end detectionStep()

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
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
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
		return $this->records->entityOrganisation?->forSource(sourceOrganisation: $sourceOrganisation) ?? $sourceOrganisation;
	}//end regionOrganisation()

	/**
	 * A new relation carrying a detector region's place, confidence and source.
	 *
	 * @param ImageRegion $region The region.
	 *
	 * @return EntityRelation The relation, without entity, chunk or file yet.
	 */
	private function regionRelation(ImageRegion $region): EntityRelation {
		$relation = new EntityRelation();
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

	/**
	 * The file's decided regions: every relation with a box not marked skipAnonymization.
	 *
	 * @param File $file The file.
	 *
	 * @return list<ImageRegion> The regions.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decidedRegions(File $file): array {
		$regions = [];
		foreach ($this->records->relations->findByFileId((int)$file->getId()) as $relation) {
			$box = $relation->getBox();
			if (is_array($box) === false || $relation->getSkipAnonymization() === true) {
				continue;
			}

			$regions[] = $this->decidedRegion(relation: $relation, box: $box);
		}

		return $regions;
	}//end decidedRegions()

	/**
	 * The region a stored relation with a box decides.
	 *
	 * @param EntityRelation       $relation The relation.
	 * @param array<string, mixed> $box      Its box.
	 *
	 * @return ImageRegion The region.
	 */
	private function decidedRegion(EntityRelation $relation, array $box): ImageRegion {
		return new ImageRegion(
			page: $relation->getPage(),
			box: OcrWords::box(value: $box, label: 'relation.box'),
			entityType: $this->entityTypeOf(relation: $relation),
			confidence: (float)$relation->getConfidence(),
			source: (string)$relation->getDetectionMethod(),
			relationId: $relation->getId()
		);
	}//end decidedRegion()

	/**
	 * The entity type of a stored relation.
	 *
	 * @param EntityRelation $relation The relation.
	 *
	 * @return string The type, or '' when the entity is gone.
	 */
	private function entityTypeOf(EntityRelation $relation): string {
		try {
			return (string)$this->records->entities->find((int)$relation->getEntityId())->getType();
		} catch (Throwable $e) {
			return '';
		}
	}//end entityTypeOf()
}//end class
