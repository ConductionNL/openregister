<?php

/**
 * Restore a deleted object together with what its delete cascaded to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use Throwable;

/**
 * Reads back what a delete wrote down and undoes it, without overwriting later work.
 *
 * A delete leaves one audit entry per object it acted on, keyed by the
 * deleted object in the indexed `trigger_object` column: a
 * `referential_integrity.cascade_delete` for every dependant it soft-deleted,
 * and a `set_null` or `set_default` for every surviving object whose
 * reference it cleared. {@see self::preview()} classifies each of those
 * objects as it is now; {@see self::restore()} runs the restores and relinks
 * in one transaction, and refuses the whole act when the caller may not write
 * one of them.
 *
 * Two classes protect other people's work: an object deleted again later, or
 * restored since, is `already`; a reference someone has set to another value
 * since is `changed`. Neither is touched.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class CascadeRestoreService {
	public const CLASS_RESTORE   = 'restore';
	public const CLASS_RELINK    = 'relink';
	public const CLASS_CHANGED   = 'changed';
	public const CLASS_GONE      = 'gone';
	public const CLASS_ALREADY   = 'already';
	public const CLASS_FORBIDDEN = 'forbidden';

	/**
	 * Every class an item can be in.
	 *
	 * @var list<string>
	 */
	public const CLASSES = [
		self::CLASS_RESTORE,
		self::CLASS_RELINK,
		self::CLASS_CHANGED,
		self::CLASS_GONE,
		self::CLASS_ALREADY,
		self::CLASS_FORBIDDEN,
	];

	/**
	 * The classes a restore leaves alone and names in its response.
	 *
	 * @var list<string>
	 */
	public const SKIPPED_CLASSES = [self::CLASS_CHANGED, self::CLASS_GONE, self::CLASS_ALREADY];

	/**
	 * The most audit rows one restore takes; a larger cascade is refused, never halved.
	 */
	public const MAX_ROWS = 5000;

	public const ACTION_CASCADE_DELETE = 'referential_integrity.cascade_delete';
	public const ACTION_SET_NULL       = 'referential_integrity.set_null';
	public const ACTION_SET_DEFAULT    = 'referential_integrity.set_default';

	/**
	 * How long before the root's own deletion a dependant's deletion may lie and
	 * still count as the same act: the cascade runs before the root is stamped,
	 * and a large cascade takes longer than a second.
	 */
	public const CASCADE_SPAN_SECONDS = 300;

	/**
	 * Marker for "the field no longer holds what the delete wrote".
	 */
	private const NOT_RELINKABLE = "\0not-relinkable";

	/**
	 * Constructor.
	 *
	 * @param CascadeRestoreStore              $store      The trail the delete wrote to, the object store, the patch
	 *                                                     path a relink writes through and the transaction.
	 * @param DeletedObjectAuthorizerInterface $authorizer The caller's rights on each object.
	 * @param DeletionWindowService            $windows    The recovery window of each dependant.
	 */
	public function __construct(
		private readonly CascadeRestoreStore $store,
		private readonly DeletedObjectAuthorizerInterface $authorizer,
		private readonly DeletionWindowService $windows,
	) {
	}//end __construct()

	/**
	 * What restoring this object with its cascade would do, written by nothing.
	 *
	 * @param ObjectEntity           $root The soft-deleted object.
	 * @param DateTimeImmutable|null $now  The moment windows are judged at (now when null).
	 *
	 * @return CascadeRestorePlan Every object the delete acted on, classified.
	 *
	 * @throws CascadeRestoreRefusedException 409 when the cascade is over {@see self::MAX_ROWS}.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function preview(ObjectEntity $root, ?DateTimeImmutable $now=null): CascadeRestorePlan {
		$rootUuid = (string)$root->getUuid();
		$rows     = $this->cascadeEvidence(rootUuid: $rootUuid);
		$context  = new CascadeRestoreContext(
			root: $root,
			now: ($now ?? new DateTimeImmutable()),
			found: $this->foundObjects(rows: $rows, rootUuid: $rootUuid)
		);
		$items    = [];
		foreach (self::distinctRows(rows: $rows, rootUuid: $rootUuid) as $row) {
			$items[] = $this->classify(row: $row, context: $context);
		}

		return new CascadeRestorePlan(root: $rootUuid, cascadeKnown: $rows !== [], items: $items);
	}//end preview()

	/**
	 * The audit entries a delete of the root wrote for the objects it acted on.
	 *
	 * @param string $rootUuid The root.
	 *
	 * @return list<AuditRecordInterface> The cascade evidence.
	 *
	 * @throws CascadeRestoreRefusedException 409 when the cascade is over {@see self::MAX_ROWS}.
	 */
	private function cascadeEvidence(string $rootUuid): array {
		$rows = $this->store->auditTrails->findTriggeredActions(
			triggerObject: $rootUuid,
			options: new ActionLookupOptions(
				actions: [self::ACTION_CASCADE_DELETE, self::ACTION_SET_NULL, self::ACTION_SET_DEFAULT],
				limit: (self::MAX_ROWS + 1)
			)
		);
		if (count($rows) > self::MAX_ROWS) {
			throw CascadeRestoreRefusedException::tooLarge(cap: self::MAX_ROWS);
		}

		return $rows;
	}//end cascadeEvidence()

	/**
	 * The rows naming an object other than the root, each object, action and property once.
	 *
	 * @param list<AuditRecordInterface> $rows     The cascade evidence.
	 * @param string                     $rootUuid The root.
	 *
	 * @return list<AuditRecordInterface> The first row of each.
	 */
	private static function distinctRows(array $rows, string $rootUuid): array {
		$distinct = [];
		$seen     = [];
		foreach ($rows as $row) {
			$uuid = (string)$row->getObjectUuid();
			$key  = $uuid.'|'.$row->getAction().'|'.(string)(($row->getChanged() ?? [])['property'] ?? '');
			if ($uuid === '' || $uuid === $rootUuid || isset($seen[$key]) === true) {
				continue;
			}

			$seen[$key] = true;
			$distinct[] = $row;
		}

		return $distinct;
	}//end distinctRows()

	/**
	 * Restore the object and, unless told not to, what its delete cascaded to, as one act.
	 *
	 * Every restore and relink runs in one transaction: a failure in any of
	 * them rolls back the root as well, so nobody is left with half a tree.
	 *
	 * @param ObjectEntity $root    The soft-deleted object; the caller has checked `update` on it.
	 * @param bool         $cascade False restores the object alone, as before this change.
	 *
	 * @return CascadeRestoreResult The dependants brought back and the references put back.
	 *
	 * @throws CascadeRestoreRefusedException 403 when one object may not be restored, 409 over the cap.
	 * @throws Throwable When a write fails; nothing is kept.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restore(ObjectEntity $root, bool $cascade): CascadeRestoreResult {
		if ($cascade === false) {
			$this->store->objects->restoreObject(uuid: (string)$root->getUuid());

			return new CascadeRestoreResult(dependants: [], relinked: 0);
		}

		$plan = $this->preview(root: $root);
		if ($plan->isForbidden() === true) {
			throw CascadeRestoreRefusedException::forbidden(plan: $plan);
		}

		return $this->restoreInOneTransaction(root: $root, plan: $plan);
	}//end restore()

	/**
	 * Restore the root, its dependants and its references in one transaction; any failure rolls all of it back.
	 *
	 * @param ObjectEntity       $root The soft-deleted object.
	 * @param CascadeRestorePlan $plan Its plan, not forbidden.
	 *
	 * @return CascadeRestoreResult The dependants brought back and the references put back.
	 *
	 * @throws Throwable When a write fails; nothing is kept.
	 */
	private function restoreInOneTransaction(ObjectEntity $root, CascadeRestorePlan $plan): CascadeRestoreResult {
		$this->store->db->beginTransaction();
		try {
			$this->store->objects->restoreObject(uuid: (string)$root->getUuid());
			$dependants = $this->restoreDependants(plan: $plan);
			$relinked   = $this->relinkAll(plan: $plan);
			$this->store->db->commit();
		} catch (Throwable $failure) {
			$this->store->db->rollBack();
			throw $failure;
		}

		return new CascadeRestoreResult(dependants: $dependants, relinked: $relinked, plan: $plan);
	}//end restoreInOneTransaction()

	/**
	 * Restore every dependant the plan classes `restore`.
	 *
	 * @param CascadeRestorePlan $plan The plan.
	 *
	 * @return list<mixed> The restored dependants.
	 */
	private function restoreDependants(CascadeRestorePlan $plan): array {
		$dependants = [];
		foreach ($plan->ofClass(class: self::CLASS_RESTORE) as $item) {
			$dependants[] = $this->store->objects->restoreObject(uuid: $item->subject->uuid);
		}

		return $dependants;
	}//end restoreDependants()

	/**
	 * Put back every reference the plan classes `relink`.
	 *
	 * @param CascadeRestorePlan $plan The plan.
	 *
	 * @return int How many references were put back.
	 */
	private function relinkAll(CascadeRestorePlan $plan): int {
		$relinks = $plan->ofClass(class: self::CLASS_RELINK);
		foreach ($relinks as $item) {
			$this->relink(item: $item);
		}

		return count($relinks);
	}//end relinkAll()

	/**
	 * Put one cleared reference back through the patch path, so validation, events and the audit apply.
	 *
	 * @param CascadeRestoreItem $item A relink item.
	 *
	 * @return void
	 */
	private function relink(CascadeRestoreItem $item): void {
		$this->store->operations->patchObject(
			patch: new ObjectPatch(
				objectId: $item->subject->uuid,
				data: [(string)$item->relink->property => $item->relink->relinkTo],
				target: new ObjectFindTarget(register: $item->relink->register, schema: $item->relink->schemaRef)
			)
		);
	}//end relink()

	/**
	 * The objects the rows name, found in one batched lookup across the magic tables, keyed by uuid.
	 *
	 * The lookup reads every stored column: the plain batched lookup fills only the name, register, schema and data,
	 * so each dependant would read as never deleted and be classed `already`, and a cascade restore would bring
	 * none of them back.
	 *
	 * @param list<AuditRecordInterface> $rows     The cascade evidence.
	 * @param string           $rootUuid The root, which is not looked up again.
	 *
	 * @return array<string, ObjectEntity> The objects that still exist, deleted or not.
	 */
	private function foundObjects(array $rows, string $rootUuid): array {
		$uuids = self::dependantUuids(rows: $rows, rootUuid: $rootUuid);
		if ($uuids === []) {
			return [];
		}

		$found = [];
		foreach ($this->store->objects->findStoredAcrossAllMagicTables(uuids: $uuids, includeDeleted: true) as $object) {
			$found[(string)$object->getUuid()] = $object;
		}

		return $found;
	}//end foundObjects()

	/**
	 * The distinct uuids the rows name, other than the root.
	 *
	 * @param list<AuditRecordInterface> $rows     The cascade evidence.
	 * @param string                     $rootUuid The root.
	 *
	 * @return list<array-key> The uuids, in first-seen order.
	 */
	private static function dependantUuids(array $rows, string $rootUuid): array {
		$uuids = [];
		foreach ($rows as $row) {
			$uuid = (string)$row->getObjectUuid();
			if ($uuid !== '' && $uuid !== $rootUuid) {
				$uuids[$uuid] = true;
			}
		}

		return array_keys($uuids);
	}//end dependantUuids()

	/**
	 * The class of one object the delete acted on.
	 *
	 * @param AuditRecordInterface  $row     The audit entry the delete wrote for it.
	 * @param CascadeRestoreContext $context The object being restored, the moment windows are judged at and the
	 *                                       objects as they are now.
	 *
	 * @return CascadeRestoreItem The classified item.
	 */
	private function classify(AuditRecordInterface $row, CascadeRestoreContext $context): CascadeRestoreItem {
		$uuid   = (string)$row->getObjectUuid();
		$object = $context->objectOf(uuid: $uuid);
		if ($object === null) {
			return new CascadeRestoreItem(
				class: self::CLASS_GONE,
				reason: 'destroyed',
				subject: new CascadeRestoreSubject(uuid: $uuid, schema: self::schemaOfRow(row: $row))
			);
		}

		if ($row->getAction() === self::ACTION_CASCADE_DELETE) {
			return $this->classifyDependant(object: $object, context: $context);
		}

		return $this->classifySurvivor(row: $row, object: $object);
	}//end classify()

	/**
	 * The class of an object the delete soft-deleted with the root.
	 *
	 * @param ObjectEntity          $object  The dependant as it is now.
	 * @param CascadeRestoreContext $context The object being restored and the moment its window is judged at.
	 *
	 * @return CascadeRestoreItem Restore, or why not.
	 */
	private function classifyDependant(ObjectEntity $object, CascadeRestoreContext $context): CascadeRestoreItem {
		$now = $context->now;
		if ($object->isSoftDeleted() === false) {
			return $this->item(object: $object, verdict: new CascadeVerdict(class: self::CLASS_ALREADY, reason: 'restored or recreated since'));
		}

		if (self::deletedWith(object: $object, root: $context->root) === false) {
			return $this->item(object: $object, verdict: new CascadeVerdict(class: self::CLASS_ALREADY, reason: 'deleted again later, by another act'));
		}

		if ($this->windowPassed(object: $object, now: $now) === true) {
			return $this->item(object: $object, verdict: new CascadeVerdict(class: self::CLASS_GONE, reason: 'its recovery window has passed'));
		}

		$item = $this->item(object: $object, verdict: new CascadeVerdict(class: self::CLASS_RESTORE, reason: 'deleted with this object'));

		return $this->writable(item: $item, object: $object);
	}//end classifyDependant()

	/**
	 * Whether a dependant's recovery window has passed at the moment judged.
	 *
	 * @param ObjectEntity      $object The dependant.
	 * @param DateTimeImmutable $now    The moment windows are judged at.
	 *
	 * @return bool
	 */
	private function windowPassed(ObjectEntity $object, DateTimeImmutable $now): bool {
		$window = $this->windows->windowOf(
			query: new DeletionWindowQuery(object: $object, schema: $this->authorizer->resolveSchema(object: $object), now: $now)
		);

		return $window !== null && $window->destroyableFrom() <= $now;
	}//end windowPassed()

	/**
	 * The class of a surviving object whose reference the delete cleared or defaulted.
	 *
	 * The rule a reversal follows everywhere: a value is written back only
	 * where the field still holds what the delete wrote, and an array only
	 * gains the uuid back when it is absent.
	 *
	 * @param AuditRecordInterface   $row    The set_null or set_default entry.
	 * @param ObjectEntity $object The survivor as it is now.
	 *
	 * @return CascadeRestoreItem Relink, or why not.
	 */
	private function classifySurvivor(AuditRecordInterface $row, ObjectEntity $object): CascadeRestoreItem {
		$verdict = self::survivorVerdict(row: $row, object: $object);
		$item    = $this->item(object: $object, verdict: $verdict);
		if ($verdict->class !== self::CLASS_RELINK) {
			return $item;
		}

		return $this->writable(item: $item, object: $object);
	}//end classifySurvivor()

	/**
	 * The verdict on a survivor: gone when the entry records no reference, changed when it was deleted since, else as its field allows.
	 *
	 * @param AuditRecordInterface $row    The set_null or set_default entry.
	 * @param ObjectEntity         $object The survivor as it is now.
	 *
	 * @return CascadeVerdict
	 */
	private static function survivorVerdict(AuditRecordInterface $row, ObjectEntity $object): CascadeVerdict {
		$changed  = ($row->getChanged() ?? []);
		$property = (string)($changed['property'] ?? '');
		if ($property === '' || ($changed['previousValue'] ?? null) === null) {
			return new CascadeVerdict(class: self::CLASS_GONE, reason: 'the entry does not record the reference', property: $property);
		}

		if ($object->isSoftDeleted() === true) {
			return new CascadeVerdict(class: self::CLASS_CHANGED, reason: 'deleted since', property: $property);
		}

		return self::fieldVerdict(row: $row, object: $object);
	}//end survivorVerdict()

	/**
	 * The verdict on a live survivor's field: relink while it still holds what the delete wrote, else already linked or changed.
	 *
	 * @param AuditRecordInterface $row    The entry; it records the property and the previous value.
	 * @param ObjectEntity         $object The survivor as it is now, not deleted.
	 *
	 * @return CascadeVerdict
	 */
	private static function fieldVerdict(AuditRecordInterface $row, ObjectEntity $object): CascadeVerdict {
		$changed  = ($row->getChanged() ?? []);
		$property = (string)$changed['property'];
		$current  = ($object->getObject()[$property] ?? null);
		$relinkTo = self::relinkValue(row: $row, current: $current);
		if ($relinkTo === self::NOT_RELINKABLE) {
			return self::notRelinkedVerdict(current: $current, changed: $changed);
		}

		return new CascadeVerdict(
			class: self::CLASS_RELINK,
			reason: 'the field still holds what the delete wrote',
			property: $property,
			relinkTo: $relinkTo
		);
	}//end fieldVerdict()

	/**
	 * The verdict on a field that no longer holds what the delete wrote.
	 *
	 * @param mixed                $current The field's value now.
	 * @param array<string, mixed> $changed The entry's record: the property and the previous value.
	 *
	 * @return CascadeVerdict Already linked, or changed.
	 */
	private static function notRelinkedVerdict(mixed $current, array $changed): CascadeVerdict {
		[$class, $reason] = self::notRelinked(current: $current, previous: $changed['previousValue']);

		return new CascadeVerdict(class: $class, reason: $reason, property: (string)$changed['property']);
	}//end notRelinkedVerdict()

	/**
	 * The class and reason of a survivor whose field no longer holds what the delete wrote.
	 *
	 * @param mixed $current  The field's value now.
	 * @param mixed $previous The reference the delete cleared.
	 *
	 * @return array{0: string, 1: string} The class and the reason.
	 */
	private static function notRelinked(mixed $current, mixed $previous): array {
		if (self::alreadyLinked(current: $current, previous: $previous) === true) {
			return [self::CLASS_ALREADY, 'the reference is back already'];
		}

		return [self::CLASS_CHANGED, 'the field was changed since the delete'];
	}//end notRelinked()

	/**
	 * The value a relink writes, or {@see self::NOT_RELINKABLE}.
	 *
	 * @param AuditRecordInterface $row     The set_null or set_default entry; it records the previous value.
	 * @param mixed                $current The field's value now.
	 *
	 * @return mixed The value to write.
	 */
	private static function relinkValue(AuditRecordInterface $row, mixed $current): mixed {
		$changed  = ($row->getChanged() ?? []);
		$previous = $changed['previousValue'];
		if (is_array($current) === true) {
			return self::relinkIntoList(list: $current, previous: $previous);
		}

		$written = null;
		if ((string)$row->getAction() === self::ACTION_SET_DEFAULT) {
			$written = ($changed['defaultValue'] ?? null);
		}

		if ($current === $written) {
			return $previous;
		}

		return self::NOT_RELINKABLE;
	}//end relinkValue()

	/**
	 * A list field with the reference appended, or {@see self::NOT_RELINKABLE} when it holds it already.
	 *
	 * @param array<int|string, mixed> $list     The field's list now.
	 * @param mixed                    $previous The reference the delete took out.
	 *
	 * @return mixed The list to write.
	 */
	private static function relinkIntoList(array $list, mixed $previous): mixed {
		if (in_array($previous, $list, true) === true) {
			return self::NOT_RELINKABLE;
		}

		return array_merge(array_values($list), [$previous]);
	}//end relinkIntoList()

	/**
	 * Whether the field already holds the reference the delete took out.
	 *
	 * @param mixed $current  The field's value now.
	 * @param mixed $previous The reference the delete took out.
	 *
	 * @return bool True when nothing is left to put back.
	 */
	private static function alreadyLinked(mixed $current, mixed $previous): bool {
		if (is_array($current) === true) {
			return in_array($previous, $current, true);
		}

		return $current === $previous;
	}//end alreadyLinked()

	/**
	 * Whether a dependant was soft-deleted by the same act as the root.
	 *
	 * The cascade stamps its dependants just before the root, so a dependant
	 * deleted by this act carries a deletion moment no later than the root's
	 * (one second of slack for the clock) and no earlier than
	 * {@see self::CASCADE_SPAN_SECONDS} before it. An object restored and
	 * deleted again by someone else afterwards falls outside that span.
	 *
	 * @param ObjectEntity $object The dependant.
	 * @param ObjectEntity $root   The object being restored.
	 *
	 * @return bool True when both deletions belong to one act; true as well when either moment is unrecorded.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public static function deletedWith(ObjectEntity $object, ObjectEntity $root): bool {
		$dependantAt = self::deletedAt(object: $object);
		$rootAt      = self::deletedAt(object: $root);
		if ($dependantAt === null || $rootAt === null) {
			return true;
		}

		$offset = ($rootAt->getTimestamp() - $dependantAt->getTimestamp());

		return $offset >= -1 && $offset <= self::CASCADE_SPAN_SECONDS;
	}//end deletedWith()

	/**
	 * The moment an object was soft-deleted, as its deletion metadata records it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return DateTimeImmutable|null The moment, or null when unrecorded or unreadable.
	 */
	private static function deletedAt(ObjectEntity $object): ?DateTimeImmutable {
		$value = (($object->getDeleted() ?? [])['deletedAt'] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return null;
		}
	}//end deletedAt()

	/**
	 * An item for an object that exists, named the way the caller may see it.
	 *
	 * @param ObjectEntity   $object  The object.
	 * @param CascadeVerdict $verdict Its class and why, and for a survivor the reference and the value a relink writes.
	 *
	 * @return CascadeRestoreItem The item.
	 */
	private function item(ObjectEntity $object, CascadeVerdict $verdict): CascadeRestoreItem {
		return new CascadeRestoreItem(
			class: $verdict->class,
			reason: $verdict->reason,
			subject: $this->subjectOf(object: $object),
			relink: new CascadeRelink(
				property: $verdict->property,
				relinkTo: $verdict->relinkTo,
				register: $object->getRegister(),
				schemaRef: $object->getSchema()
			)
		);
	}//end item()

	/**
	 * An object that exists, named the way the caller may see it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return CascadeRestoreSubject Its uuid, its schema as the caller may name it, and whether the caller may read it.
	 */
	private function subjectOf(ObjectEntity $object): CascadeRestoreSubject {
		$schema = $this->authorizer->resolveSchema(object: $object);
		$name   = null;
		if ($schema !== null) {
			$name = (string)($schema->getSlug() ?? $schema->getId());
		} else if ($object->getSchema() !== null) {
			$name = (string)$object->getSchema();
		}

		return new CascadeRestoreSubject(
			uuid: (string)$object->getUuid(),
			schema: $name,
			visible: $this->authorizer->userMayActOnDeletedObject(object: $object, action: 'read')
		);
	}//end subjectOf()

	/**
	 * The item, or a forbidden one when the caller may not write the object.
	 *
	 * @param CascadeRestoreItem $item   A restore or relink item.
	 * @param ObjectEntity       $object The object it writes.
	 *
	 * @return CascadeRestoreItem The item as it stands, or forbidden.
	 */
	private function writable(CascadeRestoreItem $item, ObjectEntity $object): CascadeRestoreItem {
		if ($this->authorizer->userMayActOnDeletedObject(object: $object, action: 'update') === true) {
			return $item;
		}

		return new CascadeRestoreItem(
			class: self::CLASS_FORBIDDEN,
			reason: 'you may not update it',
			subject: new CascadeRestoreSubject(uuid: $item->subject->uuid, schema: $item->subject->schema, visible: false)
		);
	}//end writable()

	/**
	 * The schema of an object that no longer exists, as its audit entry names it.
	 *
	 * @param AuditRecordInterface $row The entry.
	 *
	 * @return string|null The schema id, or null.
	 */
	private static function schemaOfRow(AuditRecordInterface $row): ?string {
		$schema = $row->getSchema();
		if ($schema === null) {
			return null;
		}

		return (string)$schema;
	}//end schemaOfRow()
}//end class
