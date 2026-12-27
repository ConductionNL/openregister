<?php

/**
 * OpenRegister RelatedRetentionRecalculationJob
 *
 * Recalculates the destruction date of every record that reads its source
 * date off one changed record, through a relation-based derivation method.
 * A client's end date moves, and its contact persons follow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup;
use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionWork;
use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules;
use OCA\OpenRegister\BackgroundJob\Support\RetentionDependantPlace;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Follows one changed record's date into the records that depend on it.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Reads three mappers and two archival services by nature
 */
class RelatedRetentionRecalculationJob extends QueuedJob {

	/**
	 * How many dependants are recalculated before the next batch is logged.
	 *
	 * @var int
	 */
	public const BATCH = 500;

	/**
	 * Lookup, taken from the constructor bundle.
	 *
	 * @var RelatedRetentionLookup
	 */
	private readonly RelatedRetentionLookup $lookup;

	/**
	 * Rules, taken from the constructor bundle.
	 *
	 * @var RelatedRetentionRules
	 */
	private readonly RelatedRetentionRules $rules;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Objects, taken from the constructor bundle.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objects;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime           $runtime The job runtime: scheduler clock and run log.
	 * @param RelatedRetentionWork $work    The dependant lookup, retention rules and the object operations.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function __construct(
		JobRuntime $runtime,
		RelatedRetentionWork $work,
	) {
		$this->lookup = $work->inputs->lookup;
		$this->rules = $work->inputs->rules;
		$this->logger = $runtime->logger;
		$this->objects = $work->objects;
		parent::__construct(time: $runtime->time);
	}//end __construct()

	/**
	 * Recalculate the dependants of one source record.
	 *
	 * @param mixed $argument `['uuid' => string]`, the record whose date changed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	#[\Override]
	protected function run($argument): void {
		$uuid = self::uuidOf(argument: $argument);
		if ($uuid === '') {
			$this->logger->warning('[RelatedRetentionRecalculationJob] queued without a uuid; nothing to do');
			return;
		}

		try {
			$this->recalculateDependantsOf(uuid: $uuid);
		} catch (Throwable $failure) {
			$this->logger->error(
				sprintf('[RelatedRetentionRecalculationJob] dependants of %s failed: %s', $uuid, $failure->getMessage())
			);
		}
	}//end run()

	/**
	 * The trimmed `uuid` of the job argument, or '' when there is none.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return string The uuid.
	 */
	private static function uuidOf(mixed $argument): string {
		if (is_array($argument) === false) {
			return '';
		}

		return trim((string)($argument['uuid'] ?? ''));
	}//end uuidOf()

	/**
	 * Recalculate and store every dependant of a source record.
	 *
	 * Runs as the system, whatever process runs the job. Under `occ` or system
	 * cron the mappers already trust a caller without a user; a job run by a web
	 * or AJAX cron request has no user either but is not trusted, so the relation
	 * lookup kept only rows without an organisation and every dependant that has
	 * one was silently left on its old date.
	 *
	 * @param string $uuid The source record's uuid
	 *
	 * @return int How many dependants got a new destruction date
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function recalculateDependantsOf(string $uuid): int {
		return $this->objects->runAsSystem(fn (): int => $this->recalculateAsSystem(uuid: $uuid));
	}//end recalculateDependantsOf()

	/**
	 * Recalculate and store every dependant of a source record, inside the system scope.
	 *
	 * @param string $uuid The source record's uuid
	 *
	 * @return int How many dependants got a new destruction date
	 */
	private function recalculateAsSystem(string $uuid): int {
		$this->lookup->objectMapper->invalidateTableMemos();
		$source = $this->lookup->objectMapper->find(identifier: $uuid, _rbac: false, _multitenancy: false);
		$sourceSchema = $this->lookup->schemaMapper->find(id: (string)$source->getSchema(), _rbac: false, _multitenancy: false);

		$changed = 0;
		foreach ($this->rules->index->dependantsOf(source: $sourceSchema) as $dependant) {
			$changed += $this->recalculateDependant(uuid: $uuid, dependant: $dependant);
		}

		return $changed;
	}//end recalculateAsSystem()

	/**
	 * Recalculate one dependant schema's objects that point at the source, in every register holding it.
	 *
	 * @param string               $uuid      The source object's uuid.
	 * @param array<string, mixed> $dependant The dependant schema and its relation.
	 *
	 * @return int How many objects changed.
	 */
	private function recalculateDependant(string $uuid, array $dependant): int {
		$schema  = $dependant['schema'];
		$changed = 0;
		foreach ($this->lookup->registerMapper->getAllRegisterIdsWithSchema((int)$schema->getId()) as $registerId) {
			$register = $this->lookup->registerMapper->find(id: $registerId, _rbac: false, _multitenancy: false);
			$place    = new RetentionDependantPlace(sourceUuid: $uuid, relation: $dependant['relation'], register: $register, schema: $schema);
			$changed += $this->recalculateRows(rows: $this->dependantRows(place: $place, registerId: $registerId), place: $place);
		}

		return $changed;
	}//end recalculateDependant()

	/**
	 * The objects of a place's schema in one register whose relation points at the source.
	 *
	 * @param RetentionDependantPlace $place      The source, relation and schema.
	 * @param int|string              $registerId The register to look in.
	 *
	 * @return array<int, ObjectEntity> The dependant objects.
	 */
	private function dependantRows(RetentionDependantPlace $place, int|string $registerId): array {
		return $this->lookup->objectMapper->findByRelationBatchIn(
			ref: new RegisterSchemaRef(register: (int)$registerId, schema: (int)$place->schema->getId()),
			lookup: new RelationBatchLookup(uuids: [$place->sourceUuid], fieldName: $place->relation, additionalFieldNames: [$place->relation])
		);
	}//end dependantRows()

	/**
	 * Recalculate the rows found for one place, in batches.
	 *
	 * @param array<int, ObjectEntity> $rows  The dependant objects.
	 * @param RetentionDependantPlace  $place Where they were found.
	 *
	 * @return int How many objects changed.
	 */
	private function recalculateRows(array $rows, RetentionDependantPlace $place): int {
		$changed = 0;
		foreach (array_chunk($rows, self::BATCH) as $batch) {
			$changed += $this->recalculateBatch(batch: $batch, place: $place);
		}

		return $changed;
	}//end recalculateRows()

	/**
	 * Recalculate one batch of candidate dependants.
	 *
	 * @param list<ObjectEntity>      $batch The candidates
	 * @param RetentionDependantPlace $place The source they refer to and where they live
	 *
	 * @return int How many got a new destruction date
	 */
	private function recalculateBatch(array $batch, RetentionDependantPlace $place): int {
		$changed = 0;
		foreach ($batch as $object) {
			if ($this->recalculateOne(object: $object, place: $place) === true) {
				$changed++;
			}
		}

		return $changed;
	}//end recalculateBatch()

	/**
	 * Recalculate one candidate dependant; a failure is logged, not thrown.
	 *
	 * A candidate found through the relation index may point at the source
	 * from another property; only one whose derivation reference is the
	 * source is recalculated.
	 *
	 * @param ObjectEntity            $object The candidate
	 * @param RetentionDependantPlace $place  The source it refers to and where it lives
	 *
	 * @return bool True when it got a new destruction date
	 */
	private function recalculateOne(ObjectEntity $object, RetentionDependantPlace $place): bool {
		if ($this->refersToSource(object: $object, place: $place) === false) {
			return false;
		}

		try {
			return $this->storeFollowed(object: $object, place: $place);
		} catch (Throwable $failure) {
			$this->logger->warning(
				sprintf('[RelatedRetentionRecalculationJob] could not recalculate %s from %s: %s', $object->getUuid(), $place->sourceUuid, $failure->getMessage())
			);

			return false;
		}
	}//end recalculateOne()

	/**
	 * Whether the candidate's relation still refers to the source.
	 *
	 * @param ObjectEntity            $object The candidate
	 * @param RetentionDependantPlace $place  The source it refers to and where it lives
	 *
	 * @return bool
	 */
	private function refersToSource(ObjectEntity $object, RetentionDependantPlace $place): bool {
		$reference = $this->rules->calculator->referenceOf(value: ($object->getObject()[$place->relation] ?? null));

		return $reference !== null && str_ends_with($reference, $place->sourceUuid) === true;
	}//end refersToSource()

	/**
	 * Re-read one dependant whole, let its destruction date follow the source and store it when it moved.
	 *
	 * @param ObjectEntity            $object The candidate, as the relation lookup filled it
	 * @param RetentionDependantPlace $place  Where it lives
	 *
	 * @return bool True when it got a new destruction date
	 */
	private function storeFollowed(ObjectEntity $object, RetentionDependantPlace $place): bool {
		// The relation lookup fills only name and data; an update writes the whole row.
		$stored = $this->lookup->objectMapper->find(
			identifier: (string)$object->getUuid(),
			register: $place->register,
			schema: $place->schema,
			_rbac: false,
			_multitenancy: false
		);
		if ($this->rules->retention->followSourceDate(object: $stored, schema: $place->schema) === false) {
			return false;
		}

		$this->lookup->objectMapper->update(entity: $stored, register: $place->register, schema: $place->schema);

		return true;
	}//end storeFollowed()
}//end class
