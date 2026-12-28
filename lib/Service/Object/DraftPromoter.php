<?php

/**
 * DraftPromoter — makes a named draft the published version of its object.
 *
 * Per field the draft changes, the value the object had at the draft's base
 * version is compared with the published value. A field changed on both sides
 * to different values is a conflict, and promotion is refused with those
 * fields. Without conflicts the draft's data is saved through the normal save
 * path, so validation, access rules, hooks and the audit trail all run once,
 * and the draft is deleted in the same transaction. An administrator may
 * promote over conflicts; the audit entry then names the overwritten fields.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\IGroupManager;
use Throwable;

/**
 * Promotion of a draft, with per-field conflict detection.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */
class DraftPromoter {

	/**
	 * The audit action of a promotion.
	 *
	 * @var string
	 */
	public const AUDIT_ACTION = 'draft.promoted';

	/**
	 * Constructor.
	 *
	 * @param DraftService         $drafts Who may touch a draft, and the merged data.
	 * @param DraftPromotionWrites $writes The draft store, the audit trail, the save path and the transaction.
	 * @param IGroupManager        $groups Who is an administrator.
	 */
	public function __construct(
		private readonly DraftService $drafts,
		private readonly DraftPromotionWrites $writes,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * Make the draft the published version and delete it.
	 *
	 * @param DraftVersion $draft  The draft.
	 * @param DraftAccess  $access The published object, its schema and the calling user.
	 * @param bool         $force  Promote over conflicts (administrators only).
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws NotAuthorizedException When the caller may not change the object, or forces without being an administrator.
	 * @throws DraftConflictException When fields the draft changes were changed on the published object too.
	 * @throws Throwable              What the save refuses with (validation, hooks); nothing is changed then.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The force flag is the route's own parameter.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function promote(DraftVersion $draft, DraftAccess $access, bool $force=false): ObjectEntity {
		$this->requireMayPromote(access: $access, force: $force);
		$object    = $access->object;
		$states    = new DraftBaseAndLive(base: $this->baseData(object: $object, draft: $draft), live: self::dataOf(object: $object));
		$conflicts = self::conflicts(delta: ($draft->getDelta() ?? []), states: $states);
		self::requireNoConflicts(conflicts: $conflicts, force: $force);

		return $this->inTransaction(
			work: function () use ($draft, $access, $states, $conflicts): ObjectEntity {
				$saved = $this->saveMerged(draft: $draft, access: $access);
				$this->recordPromotion(saved: $saved, context: self::auditContext(draft: $draft, live: $states->live) + self::overwrites(conflicts: $conflicts));
				$this->writes->draftVersions->delete(entity: $draft);
				return $saved;
			}
		);
	}//end promote()

	/**
	 * Refuse a promotion over conflicting changes unless it is forced.
	 *
	 * @param array<int, array{field: string, draft: mixed, live: mixed}> $conflicts The conflicting fields.
	 * @param bool                                                        $force     Whether the caller promotes over conflicts.
	 *
	 * @return void
	 *
	 * @throws DraftConflictException When there are conflicts and the promotion is not forced.
	 */
	private static function requireNoConflicts(array $conflicts, bool $force): void {
		if ($conflicts !== [] && $force === false) {
			throw new DraftConflictException(conflicts: $conflicts);
		}
	}//end requireNoConflicts()

	/**
	 * Save the published object with the draft's changes merged in, through the normal save path.
	 *
	 * @param DraftVersion $draft  The draft.
	 * @param DraftAccess  $access The published object and its schema.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws Throwable What the save refuses with (validation, hooks).
	 */
	private function saveMerged(DraftVersion $draft, DraftAccess $access): ObjectEntity {
		return $this->writes->saveMerged(merged: $this->drafts->merged(object: $access->object, draft: $draft), access: $access);
	}//end saveMerged()

	/**
	 * Write the promotion's audit trail row on the saved object.
	 *
	 * @param ObjectEntity         $saved   The saved object.
	 * @param array<string, mixed> $context The audit context of the promotion.
	 *
	 * @return void
	 */
	private function recordPromotion(ObjectEntity $saved, array $context): void {
		$this->writes->recordPromotion(event: new ObjectAuditEvent(object: $saved, action: self::AUDIT_ACTION, context: $context));
	}//end recordPromotion()

	/**
	 * Refuse a caller who may not change the object, or who forces without being an administrator.
	 *
	 * @param DraftAccess $access The object, its schema and the caller.
	 * @param bool        $force  Whether the caller promotes over conflicts.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not promote this way.
	 */
	private function requireMayPromote(DraftAccess $access, bool $force): void {
		$caller = $access->caller;
		if ($caller === null || $this->drafts->mayCreate(access: $access) === false) {
			throw new NotAuthorizedException(message: 'Promoting a draft needs the right to change this object.');
		}

		if ($force === true && $this->groups->isAdmin($caller) !== true) {
			throw new NotAuthorizedException(message: 'Only an administrator may promote a draft over conflicting changes.');
		}
	}//end requireMayPromote()

	/**
	 * Run the promotion's writes in one transaction.
	 *
	 * A hook refuses before the object is written; what the refusing hook
	 * stored itself (a held change) is kept, so that refusal commits. The
	 * draft stays then. Any other failure rolls everything back.
	 *
	 * @param callable(): ObjectEntity $work The writes.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws Throwable What the writes refuse with.
	 */
	private function inTransaction(callable $work): ObjectEntity {
		$this->writes->db->beginTransaction();
		try {
			$saved = $work();
			$this->writes->db->commit();
		} catch (HookStoppedException $stopped) {
			$this->writes->db->commit();
			throw $stopped;
		} catch (Throwable $failure) {
			$this->writes->db->rollBack();
			throw $failure;
		}

		return $saved;
	}//end inTransaction()

	/**
	 * The fields the draft and the published object both changed, to different values.
	 *
	 * A field is not a conflict when the published value still equals the
	 * base value, or already equals the draft's value. With no known base
	 * (null), every field whose published value differs from the draft's is
	 * a conflict: an unprovable base never lets a change be overwritten silently.
	 *
	 * @param array<string, mixed> $delta  The draft's changed fields.
	 * @param DraftBaseAndLive     $states The object's data at the draft's base version and as published.
	 *
	 * @return array<int, array{field: string, draft: mixed, live: mixed}>
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public static function conflicts(array $delta, DraftBaseAndLive $states): array {
		$conflicts = [];
		foreach ($delta as $field => $value) {
			$field = (string)$field;
			if ($states->liveHolds(field: $field, value: $value) === true || $states->unchangedSinceBase(field: $field) === true) {
				continue;
			}

			$conflicts[] = ['field' => $field, 'draft' => $value, 'live' => ($states->live[$field] ?? null)];
		}

		return $conflicts;
	}//end conflicts()

	/**
	 * The object's data at the draft's base version, or null when it cannot be told.
	 *
	 * @param ObjectEntity $object The published object.
	 * @param DraftVersion $draft  The draft.
	 *
	 * @return array<string, mixed>|null
	 */
	private function baseData(ObjectEntity $object, DraftVersion $draft): ?array {
		$base = $draft->getBaseVersion();
		if ($base === $object->getVersion()) {
			return self::dataOf(object: $object);
		}

		if ($base === null || $base === '') {
			return null;
		}

		return $this->dataAtVersion(object: $object, version: $base);
	}//end baseData()

	/**
	 * The object's data as the audit trail rebuilds it at one version, or null when it cannot.
	 *
	 * @param ObjectEntity $object  The published object.
	 * @param string       $version The version.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dataAtVersion(ObjectEntity $object, string $version): ?array {
		$atBase = $this->writes->objectAtVersion(object: $object, version: $version);
		if ($atBase === null) {
			return null;
		}

		return self::dataOf(object: $atBase);
	}//end dataAtVersion()

	/**
	 * What the promotion entry on the audit trail records.
	 *
	 * @param DraftVersion         $draft The draft.
	 * @param array<string, mixed> $live  The published data before promotion.
	 *
	 * @return array<string, mixed>
	 */
	private static function auditContext(DraftVersion $draft, array $live): array {
		$fields   = array_map('strval', array_keys(($draft->getDelta() ?? [])));
		$previous = [];
		foreach ($fields as $field) {
			$previous[$field] = ($live[$field] ?? null);
		}

		return [
			'draft'       => (string)$draft->getDraftKey(),
			'name'        => (string)$draft->getName(),
			'baseVersion' => $draft->getBaseVersion(),
			'fields'      => $fields,
			'previous'    => $previous,
		];
	}//end auditContext()

	/**
	 * Whether the promotion was forced, and over which fields, for the audit trail.
	 *
	 * @param array<int, array{field: string, draft: mixed, live: mixed}> $conflicts The conflicts promoted over.
	 *
	 * @return array{forced: bool, overwritten: list<string>}
	 */
	private static function overwrites(array $conflicts): array {
		return [
			'forced'      => ($conflicts !== []),
			'overwritten' => array_column($conflicts, 'field'),
		];
	}//end overwrites()

	/**
	 * An object's own data, without metadata.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed>
	 */
	private static function dataOf(ObjectEntity $object): array {
		$data = $object->getObject();

		unset($data['@self']);
		return $data;
	}//end dataOf()
}//end class
