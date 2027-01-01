<?php

/**
 * OpenRegister Referenced Calculation Refresher
 *
 * A materialised calculation that reads `@ref.<name>.<field>` is evaluated
 * when the object carrying it is saved, so it goes stale when the referenced
 * object changes that field later: a case's `hasStartableFlows` stays false
 * after its case type starts listing flows. This refresher re-saves the
 * objects that point at an updated object, through the declared
 * `x-openregister-references` (mode `relatedObject`) of their schema, when
 * one of their materialised calculations reads a field that changed. The
 * save path then materialises the new value.
 *
 * At most SYNC_LIMIT objects per dependency are re-saved in the request; for a
 * larger set one recorded recompute run over all of them is queued, once per
 * updated object while it is pending, and the operations console lists it.
 * A cascade (a re-saved object whose own referrers read what changed) is
 * queued the same way instead of re-saved in the request, so one user write
 * re-saves at most SYNC_LIMIT objects per dependency inline (#5141).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Re-saves the objects whose materialised calculations read a field of an updated object.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A re-save reads the referrers, resolves their schemas
 *   and hands each row back in its stored form; each collaborator is one of those steps.
 */
class ReferencedCalculationRefresher implements ReferencedCalculationRefresherInterface {

	/**
	 * The most objects re-saved per dependency within one save.
	 *
	 * Each re-save runs the full save path (webhooks, flow triggers) inside the
	 * user's request, so the inline set is kept small; a larger set is queued.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public const SYNC_LIMIT = 25;

	/**
	 * How deep a refresh may cascade (a refreshed object refreshing its own referrers).
	 */
	private const MAX_DEPTH = 2;

	/**
	 * The current cascade depth.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * The dependencies on a target schema found in this request, by register id and target schema id.
	 *
	 * @var array<string, array<int, array{schema: Schema, field: string, reads: array<int, string>}>>
	 */
	private array $found = [];

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog   The registers, the schemas and the rows that find the referring objects.
	 * @param ContainerInterface     $container Hands out the object service on first use.
	 * @param LoggerInterface        $logger    The logger.
	 * @param CalculationRecomputeQueueInterface|null $recomputeQueue Queues the recompute of a set larger than SYNC_LIMIT; null only logs it.
	 */
	public function __construct(
		private readonly RegisterSchemaCatalogInterface $catalog,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?CalculationRecomputeQueueInterface $recomputeQueue=null,
	) {
	}//end __construct()

	/**
	 * Re-save the objects in the updated object's register whose materialised calculations read a changed field of it.
	 *
	 * @param ObjectEntity      $updated The object as saved.
	 * @param ObjectEntity|null $old     The object before the save, null when unknown (every field counts as changed).
	 *
	 * @return integer The number of objects re-saved.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	#[\Override]
	public function refresh(ObjectEntity $updated, ?ObjectEntity $old): int {
		$uuid = (string) $updated->getUuid();
		if ($this->mayRefresh(uuid: $uuid) === false) {
			return 0;
		}

		// The cheap test first: a save that changed no field (a soft delete, a
		// lock, any metadata-only write) never loads the register's schemas.
		// Before, every update in a large register paid that load (dossiq:
		// 191 schemas, ~12 ms of each object DELETE).
		$fieldsChanged = $this->fieldsChangedBy(updated: $updated, old: $old);
		if ($fieldsChanged === []) {
			return 0;
		}

		return $this->refreshReaders(updated: $updated, change: new ReferencedChange(uuid: $uuid, changed: $fieldsChanged));
	}//end refresh()

	/**
	 * Refresh the readers of the changed fields of an object, in its register.
	 *
	 * @param ObjectEntity     $updated The object as saved.
	 * @param ReferencedChange $change  The object's uuid and every field the save changed.
	 *
	 * @return integer The number of objects re-saved.
	 */
	private function refreshReaders(ObjectEntity $updated, ReferencedChange $change): int {
		$table = $this->tableOf(object: $updated);
		if ($table === null) {
			return 0;
		}

		// The guard: nothing is read or written unless a materialised `@ref`
		// in this register reads a field of this schema that changed.
		$changed = array_values(array_intersect($this->fieldsReadFrom(table: $table), $change->changed));
		if ($changed === []) {
			return 0;
		}

		return $this->refreshOneLevelDeeper(table: $table, change: new ReferencedChange(uuid: $change->uuid, changed: $changed));
	}//end refreshReaders()

	/**
	 * Whether an object can start a refresh: it has a uuid and the nesting limit is not reached.
	 *
	 * @param string $uuid The updated object's uuid.
	 *
	 * @return bool
	 */
	private function mayRefresh(string $uuid): bool {
		return $uuid !== '' && self::$depth < self::MAX_DEPTH;
	}//end mayRefresh()

	/**
	 * The register and schema an object lives in, or null when either does not resolve.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return RegisterSchema|null
	 */
	private function tableOf(ObjectEntity $object): ?RegisterSchema {
		try {
			$target   = $this->catalog->schemas()->find(id: (string) $object->getSchema(), _rbac: false, _multitenancy: false);
			$register = $this->catalog->registers()->find(id: (string) $object->getRegister(), _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}

		return new RegisterSchema(register: $register, schema: $target);
	}//end tableOf()

	/**
	 * Every field of the table's schema that a dependent in its register reads.
	 *
	 * @param RegisterSchema $table The updated object's register and schema.
	 *
	 * @return array<int, string>
	 */
	private function fieldsReadFrom(RegisterSchema $table): array {
		return $this->readFields(dependents: $this->dependentsOf(register: $table->register, target: $table->schema));
	}//end fieldsReadFrom()

	/**
	 * The fields a save changed; every field when the previous state is unknown.
	 *
	 * @param ObjectEntity      $updated The object as saved.
	 * @param ObjectEntity|null $old     The object before the save, or null.
	 *
	 * @return array<int, string>
	 */
	private function fieldsChangedBy(ObjectEntity $updated, ?ObjectEntity $old): array {
		return $this->changedFields(new: $updated->getObject(), old: $old?->getObject());
	}//end fieldsChangedBy()

	/**
	 * Refresh the dependents one nesting level deeper, so a chain of refreshes stops at MAX_DEPTH.
	 *
	 * @param RegisterSchema   $table  The updated object's register and schema.
	 * @param ReferencedChange $change The updated object's uuid and the fields that changed.
	 *
	 * @return integer The number of objects re-saved.
	 */
	private function refreshOneLevelDeeper(RegisterSchema $table, ReferencedChange $change): int {
		self::$depth++;
		try {
			return $this->refreshIn(table: $table, change: $change);
		} finally {
			self::$depth--;
		}
	}//end refreshOneLevelDeeper()

	/**
	 * Every field of the target schema some dependent reads.
	 *
	 * @param array<int, array{schema: Schema, field: string, reads: array<int, string>}> $dependents The dependents.
	 *
	 * @return array<int, string>
	 */
	private function readFields(array $dependents): array {
		$read = [];
		foreach ($dependents as $dependent) {
			$read = [...$read, ...$dependent['reads']];
		}

		return array_values(array_unique($read));
	}//end readFields()

	/**
	 * Re-save, per schema of the register, the objects that point at the updated object and read a changed field.
	 *
	 * @param RegisterSchema   $table  The updated object's register and schema.
	 * @param ReferencedChange $change The updated object's uuid and the fields that changed.
	 *
	 * @return integer The number of objects re-saved.
	 */
	private function refreshIn(RegisterSchema $table, ReferencedChange $change): int {
		$saved = 0;
		foreach ($this->dependentsOf(register: $table->register, target: $table->schema) as $dependent) {
			if (array_intersect($dependent['reads'], $change->changed) === []) {
				continue;
			}

			$referrers = new RegisterSchema(register: $table->register, schema: $dependent['schema']);
			$saved    += $this->resave(table: $referrers, pointer: new ReferencePointer(field: $dependent['field'], uuid: $change->uuid));
		}

		return $saved;
	}//end refreshIn()

	/**
	 * Every schema of the register that reads the target schema through a materialised calculation, once per request.
	 *
	 * @param Register $register The register.
	 * @param Schema   $target   The updated object's schema.
	 *
	 * @return array<int, array{schema: Schema, field: string, reads: array<int, string>}>
	 */
	private function dependentsOf(Register $register, Schema $target): array {
		$key = $register->getId().'/'.$target->getId();
		if (isset($this->found[$key]) === true) {
			return $this->found[$key];
		}

		$dependents = [];
		foreach ((new ReferencingSchemaLoader(catalog: $this->catalog))->schemasOf(register: $register) as $schema) {
			foreach ($this->dependencies(schema: $schema, target: $target) as $field => $reads) {
				$dependents[] = ['schema' => $schema, 'field' => $field, 'reads' => $reads];
			}
		}

		$this->found[$key] = $dependents;
		return $dependents;
	}//end dependentsOf()

	/**
	 * The fields of the target schema a schema's materialised calculations read, by the field that points at it.
	 *
	 * @param Schema $schema The schema that may point at the target.
	 * @param Schema $target The updated object's schema.
	 *
	 * @return array<string, array<int, string>> The pointing field => the target fields read.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function dependencies(Schema $schema, Schema $target): array {
		return (new MaterialisedReferenceReads())->dependencies(schema: $schema, target: $target);
	}//end dependencies()

	/**
	 * Re-save the objects of a schema whose field points at the updated object.
	 *
	 * @param RegisterSchema   $table   The register and the pointing schema.
	 * @param ReferencePointer $pointer The pointing field and the updated object's uuid.
	 *
	 * @return integer The number of objects re-saved.
	 */
	private function resave(RegisterSchema $table, ReferencePointer $pointer): int {
		$rows = ($this->referrersOf(table: $table, pointer: $pointer) ?? []);
		if ($rows === []) {
			return 0;
		}

		if ($this->queuesInstead(count: count($rows)) === true && $this->queueRecompute(table: $table, pointer: $pointer) === true) {
			return 0;
		}

		return $this->resaveRows(schema: $table->schema, rows: $rows);
	}//end resave()

	/**
	 * Whether a set of referring objects is queued rather than re-saved inline.
	 *
	 * A set at the limit is queued, and so is a cascade (a refresh started by a
	 * re-save of this refresher) when a queue exists, so one user write never
	 * re-saves more than SYNC_LIMIT objects per dependency inline (#5141).
	 *
	 * @param integer $count The number of referring objects read.
	 *
	 * @return boolean True when the set is queued.
	 */
	private function queuesInstead(int $count): bool {
		$cascade = self::$depth > 1 && $this->recomputeQueue !== null;

		return $count >= self::SYNC_LIMIT || $cascade === true;
	}//end queuesInstead()

	/**
	 * Queue one recorded recompute over every object that points at the updated one, unless one is pending.
	 *
	 * Ten quick edits of a parent make one run: the argument names the parent,
	 * so the queue finds a run still waiting for it and does not add it again.
	 *
	 * @param RegisterSchema   $table   The register and the pointing schema.
	 * @param ReferencePointer $pointer The pointing field and the updated object's uuid.
	 *
	 * @return bool True when a run covers the set (queued now or pending); false when nothing can queue it.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function queueRecompute(RegisterSchema $table, ReferencePointer $pointer): bool {
		if ($this->recomputeQueue === null) {
			$this->logger->warning(
				'[ReferencedCalculationRefresher] more objects point at '.$pointer->uuid
					.' than one save refreshes; run occ openregister:rematerialise-calculations for the rest',
				['register' => $table->register->getSlug(), 'schema' => $table->schema->getSlug()]
			);
			return false;
		}

		$argument = array_merge(
			RecomputeSelection::ofFilters(filters: $pointer->filters(), actor: null)->toArgument(),
			['register' => $table->register->getId(), 'schema' => $table->schema->getId(), 'dryRun' => false]
		);
		$this->recomputeQueue->queue(argument: $argument);
		return true;
	}//end queueRecompute()

	/**
	 * The objects of a schema whose field points at the updated object, at most SYNC_LIMIT of them.
	 *
	 * @param RegisterSchema   $table   The register and the pointing schema.
	 * @param ReferencePointer $pointer The pointing field and the updated object's uuid.
	 *
	 * @return array<int, ObjectEntity>|null The referring objects, or null when they could not be read.
	 */
	private function referrersOf(RegisterSchema $table, ReferencePointer $pointer): ?array {
		try {
			return $this->catalog->tables()->findAllInRegisterSchemaTable(
				table: $table,
				listing: new ListQuery(limit: self::SYNC_LIMIT, filters: $pointer->filters())
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ReferencedCalculationRefresher] referrers could not be read',
				['schema' => $table->schema->getSlug(), 'reason' => $e->getMessage()]
			);
			return null;
		}
	}//end referrersOf()

	/**
	 * Re-save referring objects as the system, each in its stored form; a failed save is logged and not counted.
	 *
	 * @param Schema                   $schema The referring objects' schema.
	 * @param array<int, ObjectEntity> $rows   The referring objects.
	 *
	 * @return integer The number of objects re-saved.
	 */
	private function resaveRows(Schema $schema, array $rows): int {
		$saved = 0;
		foreach ($rows as $row) {
			if ($this->resaveRow(schema: $schema, row: $row) === true) {
				$saved++;
			}
		}

		return $saved;
	}//end resaveRows()

	/**
	 * Re-save one referring object as the system, in its stored form.
	 *
	 * @param Schema       $schema The referring object's schema.
	 * @param ObjectEntity $row    The referring object.
	 *
	 * @return boolean True when it was saved, false when the save failed (logged).
	 */
	private function resaveRow(Schema $schema, ObjectEntity $row): bool {
		$service = $this->container->get(ObjectOperationsInterface::class);
		try {
			$service->saveObject(
				object: $this->storedData(schema: $schema, row: $row),
				options: self::saveOptions(row: $row),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('[ReferencedCalculationRefresher] re-save failed', ['uuid' => $row->getUuid(), 'reason' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end resaveRow()

	/**
	 * A referring object's data with its string-typed values handed back as stored.
	 *
	 * The read decodes JSON held in a `type: string` property; the save must get it back as stored.
	 *
	 * @param Schema       $schema The referring object's schema.
	 * @param ObjectEntity $row    The referring object.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private function storedData(Schema $schema, ObjectEntity $row): array {
		$types = $this->container->get(StringTypedValuesRestorerInterface::class);

		return $types->restoreStringTypedValues(data: $row->getObject(), properties: $schema->getProperties());
	}//end storedData()

	/**
	 * The save options that address a referring object where it is stored.
	 *
	 * @param ObjectEntity $row The referring object.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private static function saveOptions(ObjectEntity $row): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $row->getRegister(), schema: $row->getSchema()),
			uuid: $row->getUuid()
		);
	}//end saveOptions()

	/**
	 * The top-level fields whose value differs between the old and the new data.
	 *
	 * @param array<string, mixed>      $new The data as saved.
	 * @param array<string, mixed>|null $old The data before, null when unknown.
	 *
	 * @return array<int, string>
	 */
	private function changedFields(array $new, ?array $old): array {
		if ($old === null) {
			return array_map('strval', array_keys($new));
		}

		$changed = [];
		foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $key) {
			if (json_encode($new[$key] ?? null) !== json_encode($old[$key] ?? null)) {
				$changed[] = (string) $key;
			}
		}

		return $changed;
	}//end changedFields()
}//end class
