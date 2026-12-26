<?php

/**
 * Reads what a delete's cascade left in the audit trail.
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
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;

/**
 * Finds the audit rows and the stored objects of one cascade.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class CascadeEvidence {

	/**
	 * Constructor.
	 *
	 * @param CascadeRestoreStore $store The trail the delete wrote to and the object store.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function __construct(
		private readonly CascadeRestoreStore $store,
	) {
	}//end __construct()

	/**
	 * The audit entries a delete of the root wrote for the objects it acted on.
	 *
	 * @param string $rootUuid The root.
	 *
	 * @return list<AuditRecordInterface> The cascade evidence.
	 *
	 * @throws CascadeRestoreRefusedException 409 when the cascade is over {@see CascadeRestoreService::MAX_ROWS}.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function cascadeEvidence(string $rootUuid): array {
		$rows = $this->store->auditTrails->findTriggeredActions(
			triggerObject: $rootUuid,
			options: new ActionLookupOptions(
				actions: [CascadeRestoreService::ACTION_CASCADE_DELETE, CascadeRestoreService::ACTION_SET_NULL, CascadeRestoreService::ACTION_SET_DEFAULT],
				limit: (CascadeRestoreService::MAX_ROWS + 1)
			)
		);
		if (count($rows) > CascadeRestoreService::MAX_ROWS) {
			throw CascadeRestoreRefusedException::tooLarge(cap: CascadeRestoreService::MAX_ROWS);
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
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function distinctRows(array $rows, string $rootUuid): array {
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
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function foundObjects(array $rows, string $rootUuid): array {
		$uuids = self::dependantUuids(rows: $rows, rootUuid: $rootUuid);
		if ($uuids === []) {
			return [];
		}

		$found = [];
		foreach ($this->store->objects->findStoredAcrossAllMagicTablesIncludingDeleted(uuids: $uuids) as $object) {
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
	 * The root, the moment windows are judged at, and the stored objects the rows name.
	 *
	 * @param ObjectEntity           $root The soft-deleted object.
	 * @param array                  $evidence The cascade `rows` and the `now` moment windows are judged at (now when null).
	 *
	 * @return CascadeRestoreContext What classifying each row needs.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function contextOf(ObjectEntity $root, array $evidence): CascadeRestoreContext {
		$rows = $evidence['rows'];

		return new CascadeRestoreContext(
			root: $root,
			now: ($evidence['now'] ?? new DateTimeImmutable()),
			found: $this->foundObjects(rows: $rows, rootUuid: (string)$root->getUuid())
		);
	}//end contextOf()
}//end class
