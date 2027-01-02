<?php

/**
 * OpenRegister MergeReverseFkRelinker
 *
 * Repoints the source records that point at the merged-away master through
 * a back-reference (the survivorship annotation's reverse-FK mode) onto the
 * survivor, and returns one move per repointed record so a reversal can put
 * it back. A source that cannot be queried or saved is logged and skipped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The reverse-FK relink of a merge.
 *
 * @spec openspec/specs/mdm-reverse-fk-source-resolution/spec.md
 */
final class MergeReverseFkRelinker {

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService        Object query path (RBAC + tenant scoped).
	 * @param MergeObjectStore          $store                Saves a moved source record in place.
	 * @param SourceRecordResolver      $sourceRecordResolver Reads the reverse-FK descriptor and its schema filter.
	 * @param LoggerInterface           $logger               PSR logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly MergeObjectStore $store,
		private readonly SourceRecordResolver $sourceRecordResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Reverse-FK relink: rewrite each of the losing master's source objects'
	 * back-reference field to the surviving master's uuid (a persisted write
	 * per source object), returning the list of moves for the reversal
	 * snapshot. Unresolvable/failed writes are logged and skipped.
	 *
	 * The survivorship config (carrying the reverse-FK `sourceLink`) is the
	 * pair's schema's; the losing master's register is the source register
	 * when the annotation omits one (the magic-table query needs it).
	 *
	 * @param MergeRun $run The merge: the pair, and both master references as the caller gave them.
	 * @param array<string, mixed> $survivorshipConfig The schema's `x-openregister-survivorship` annotation.
	 *
	 * @return array<int, array{sourceUuid: string, referenceField: string, prior: string}>
	 *
	 * @spec openspec/specs/mdm-reverse-fk-source-resolution/spec.md
	 */
	public function relinkReverseFk(MergeRun $run, array $survivorshipConfig): array {
		$descriptor         = $this->sourceRecordResolver->reverseFkDescriptor(config: $survivorshipConfig);
		if ($descriptor === null) {
			return [];
		}

		$moves = [];
		foreach ($this->heldReverseFkSources(run: $run, descriptor: $descriptor) as $object) {
			$move = $this->repointSource(run: $run, source: ['object' => $object, 'referenceField' => $descriptor['referenceField']]);
			if ($move !== null) {
				$moves[] = $move;
			}
		}

		return $moves;
	}//end relinkReverseFk()

	/**
	 * Point one source object's back-reference at the survivor and save it.
	 *
	 * @param MergeRun                                              $run    The merge.
	 * @param array{object: ObjectEntity, referenceField: string} $source The source object and its back-reference field.
	 *
	 * @return array{sourceUuid: string, referenceField: string, prior: string}|null The move, or null when the save failed.
	 */
	private function repointSource(MergeRun $run, array $source): ?array {
		$object         = $source['object'];
		$referenceField = $source['referenceField'];
		$data           = RoundTripDates::normalise(data: $object->getObject());
		$data[$referenceField] = $run->instruction->into;
		$object->setObject($data);
		if ($this->saveMovedSource(object: $object) === false) {
			return null;
		}

		return [
			'sourceUuid' => (string)$object->getUuid(),
			'referenceField' => $referenceField,
			'prior' => $run->instruction->from,
		];
	}//end repointSource()

	/**
	 * The reverse-FK sources whose back-reference still holds the losing master.
	 *
	 * @param MergeRun                                                                    $run        The merge.
	 * @param array{sourceSchema: string, referenceField: string, sourceRegister: string} $descriptor The reverse-FK descriptor.
	 *
	 * @return list<ObjectEntity> The sources to move.
	 */
	private function heldReverseFkSources(MergeRun $run, array $descriptor): array {
		return array_values(
			array_filter(
				$this->reverseFkSources(run: $run, descriptor: $descriptor),
				static fn (mixed $object): bool => self::referenceHeldBy(
					object: $object,
					field: $descriptor['referenceField']
				) === $run->instruction->from
			)
		);

	}//end heldReverseFkSources()

	/**
	 * The value a candidate's back-reference field holds.
	 *
	 * @param mixed  $object The candidate.
	 * @param string $field  The back-reference field.
	 *
	 * @return string|null The field as a string, or null when the candidate is no ObjectEntity.
	 */
	private static function referenceHeldBy(mixed $object, string $field): ?string {
		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return (string)($object->getObject()[$field] ?? '');
	}//end referenceHeldBy()

	/**
	 * The source objects whose reverse-FK field points at the losing master; none when the
	 * query fails (logged).
	 *
	 * The losing master's register is the source register when the annotation omits one
	 * (the magic-table query needs it).
	 *
	 * @param MergeRun                                                                    $run        The merge.
	 * @param array{sourceSchema: string, referenceField: string, sourceRegister: string} $descriptor The reverse-FK descriptor.
	 *
	 * @return array<int, mixed>
	 */
	private function reverseFkSources(MergeRun $run, array $descriptor): array {
		$fromUuid = $run->instruction->from;
		$filters  = $this->reverseFkFilters(run: $run, descriptor: $descriptor);

		try {
			return $this->objectService->findAll(['filters' => $filters], _rbac: true, _multitenancy: true);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Reverse-FK relink could not query sources for master "%s": %s', $fromUuid, $e->getMessage())
			);
			return [];
		}
	}//end reverseFkSources()

	/**
	 * The filters that find the losing master's source objects: their schema, register and back-reference.
	 *
	 * @param MergeRun                                                                    $run        The merge.
	 * @param array{sourceSchema: string, referenceField: string, sourceRegister: string} $descriptor The reverse-FK descriptor.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private function reverseFkFilters(MergeRun $run, array $descriptor): array {
		$sourceRegister = $descriptor['sourceRegister'];
		if ($sourceRegister === '') {
			$sourceRegister = (string)$run->pair->fromObject->getRegister();
		}

		$filters = [
			'schema' => $this->sourceRecordResolver->schemaQueryFilter(ref: $descriptor['sourceSchema'], register: $sourceRegister),
			$descriptor['referenceField'] => $run->instruction->from,
		];
		if ($sourceRegister !== '') {
			$filters['register'] = $sourceRegister;
		}

		return $filters;
	}//end reverseFkFilters()

	/**
	 * Persist a source object whose reverse-FK field now points at the surviving master;
	 * false when the write fails (logged).
	 *
	 * @param ObjectEntity $object The source object.
	 *
	 * @return bool
	 */
	private function saveMovedSource(ObjectEntity $object): bool {
		try {
			$this->store->saveInPlace(object: $object);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Reverse-FK relink could not move source "%s": %s', (string)$object->getUuid(), $e->getMessage())
			);
			return false;
		}
	}//end saveMovedSource()
}//end class
