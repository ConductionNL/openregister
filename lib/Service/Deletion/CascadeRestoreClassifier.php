<?php

/**
 * Judges what restoring a cascade would do to each object the delete touched.
 *
 * Split out of CascadeRestoreService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;

/**
 * Classifies every audit row of a cascade into a restore plan item.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class CascadeRestoreClassifier {

	/**
	 * Judges whether a survivor's reference can be restored.
	 *
	 * @var CascadeSurvivorVerdicts
	 */
	private readonly CascadeSurvivorVerdicts $verdicts;

	/**
	 * Constructor.
	 *
	 * @param DeletedObjectAuthorizerInterface $authorizer The caller's rights on each object.
	 * @param DeletionWindowService            $windows    The recovery window of each dependant.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function __construct(
		private readonly DeletedObjectAuthorizerInterface $authorizer,
		private readonly DeletionWindowService $windows,
	) {
		$this->verdicts = new CascadeSurvivorVerdicts();
	}//end __construct()

	/**
	 * The class of one object the delete acted on.
	 *
	 * @param AuditRecordInterface  $row     The audit entry the delete wrote for it.
	 * @param CascadeRestoreContext $context The object being restored, the moment windows are judged at and the
	 *                                       objects as they are now.
	 *
	 * @return CascadeRestoreItem The classified item.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function classify(AuditRecordInterface $row, CascadeRestoreContext $context): CascadeRestoreItem {
		$uuid   = (string)$row->getObjectUuid();
		$object = $context->objectOf(uuid: $uuid);
		if ($object === null) {
			return new CascadeRestoreItem(
				class: CascadeRestoreService::CLASS_GONE,
				reason: 'destroyed',
				subject: new CascadeRestoreSubject(uuid: $uuid, schema: self::schemaOfRow(row: $row))
			);
		}

		if ($row->getAction() === CascadeRestoreService::ACTION_CASCADE_DELETE) {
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
		$skip = $this->skipReason(object: $object, context: $context);
		if ($skip !== null) {
			return $this->refused(object: $object, verdict: $skip);
		}

		$verdict = new CascadeVerdict(class: CascadeRestoreService::CLASS_RESTORE, reason: 'deleted with this object');

		return $this->writable(item: $this->item(object: $object, verdict: $verdict), object: $object);
	}//end classifyDependant()

	/**
	 * Why a dependant is not restored, when it is not: its class and reason.
	 *
	 * @param ObjectEntity           $object  The dependant.
	 * @param CascadeRestoreContext $context The root and the moment windows are judged at.
	 *
	 * @return array{0: string, 1: string}|null The class and the reason, or null when it is restorable.
	 */
	private function skipReason(ObjectEntity $object, CascadeRestoreContext $context): ?array {
		if ($object->isSoftDeleted() === false) {
			return [CascadeRestoreService::CLASS_ALREADY, 'restored or recreated since'];
		}

		if ($this->deletedWith(object: $object, root: $context->root) === false) {
			return [CascadeRestoreService::CLASS_ALREADY, 'deleted again later, by another act'];
		}

		if ($this->windowPassed(object: $object, context: $context) === true) {
			return [CascadeRestoreService::CLASS_GONE, 'its recovery window has passed'];
		}

		return null;
	}//end skipReason()

	/**
	 * The item of a dependant that is not restored.
	 *
	 * @param ObjectEntity                $object  The dependant.
	 * @param array{0: string, 1: string} $verdict The class and the reason.
	 *
	 * @return CascadeRestoreItem The item.
	 */
	private function refused(ObjectEntity $object, array $verdict): CascadeRestoreItem {
		return $this->item(object: $object, verdict: new CascadeVerdict(class: $verdict[0], reason: $verdict[1]));
	}//end refused()

	/**
	 * Whether a dependant's recovery window has passed at the moment judged.
	 *
	 * @param ObjectEntity           $object  The dependant.
	 * @param CascadeRestoreContext $context The moment windows are judged at.
	 *
	 * @return bool
	 */
	private function windowPassed(ObjectEntity $object, CascadeRestoreContext $context): bool {
		$now    = $context->now;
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
		$verdict = $this->verdicts->survivorVerdict(row: $row, object: $object);
		$item    = $this->item(object: $object, verdict: $verdict);
		if ($verdict->class !== CascadeRestoreService::CLASS_RELINK) {
			return $item;
		}

		return $this->writable(item: $item, object: $object);
	}//end classifySurvivor()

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
			class: CascadeRestoreService::CLASS_FORBIDDEN,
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

	/**
	 * Whether a dependant was soft-deleted by the same act as the root.
	 *
	 * The cascade stamps its dependants just before the root, so a dependant
	 * deleted by this act carries a deletion moment no later than the root's
	 * (one second of slack for the clock) and no earlier than
	 * {@see CascadeRestoreService::CASCADE_SPAN_SECONDS} before it. An object restored and
	 * deleted again by someone else afterwards falls outside that span.
	 *
	 * @param ObjectEntity $object The dependant.
	 * @param ObjectEntity $root   The object being restored.
	 *
	 * @return bool True when both deletions belong to one act; true as well when either moment is unrecorded.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function deletedWith(ObjectEntity $object, ObjectEntity $root): bool {
		$dependantAt = $this->deletedAt(object: $object);
		$rootAt      = $this->deletedAt(object: $root);
		if ($dependantAt === null || $rootAt === null) {
			return true;
		}

		$offset = ($rootAt - $dependantAt);

		return $offset >= -1 && $offset <= CascadeRestoreService::CASCADE_SPAN_SECONDS;
	}//end deletedWith()

	/**
	 * The moment an object was soft-deleted, as its deletion metadata records it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return int|null The moment as a timestamp, or null when unrecorded or unreadable.
	 */
	private function deletedAt(ObjectEntity $object): ?int {
		$value = (($object->getDeleted() ?? [])['deletedAt'] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		$parsed = date_create_immutable($value);
		if ($parsed === false) {
			return null;
		}

		return $parsed->getTimestamp();
	}//end deletedAt()
}//end class
