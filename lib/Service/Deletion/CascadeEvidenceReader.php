<?php

/**
 * Reads the audit rows a delete wrote and the objects they name.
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

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;

/**
 * The evidence a cascade restore works from.
 *
 * Every row is keyed by the deleted root in the indexed `trigger_object`
 * column; a cascade with more rows than {@see CascadeRestoreService::MAX_ROWS}
 * is refused whole.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeEvidenceReader {

	/**
	 * The actions a cascading delete writes, whose rows a restore reads back.
	 *
	 * @var list<string>
	 */
	private const CASCADE_ACTIONS = [
		CascadeRestoreService::ACTION_CASCADE_DELETE,
		CascadeRestoreService::ACTION_SET_NULL,
		CascadeRestoreService::ACTION_SET_DEFAULT,
	];

	/**
	 * Constructor.
	 *
	 * @param CascadeRestoreStore $store The trail the delete wrote to and the object store.
	 */
	public function __construct(
		private readonly CascadeRestoreStore $store,
	) {
	}//end __construct()

	/**
	 * Every cascade, set-null and set-default row the delete of the root wrote.
	 *
	 * @param string $rootUuid The deleted object.
	 *
	 * @return list<AuditRecordInterface> The rows, oldest first.
	 *
	 * @throws CascadeRestoreRefusedException 409 when there are more than the cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function rows(string $rootUuid): array {
		$rows = $this->store->auditTrails->findTriggeredActions(
			triggerObject: $rootUuid,
			options: new ActionLookupOptions(
				actions: self::CASCADE_ACTIONS,
				limit: (CascadeRestoreService::MAX_ROWS + 1)
			)
		);
		if (count($rows) > CascadeRestoreService::MAX_ROWS) {
			throw CascadeRestoreRefusedException::tooLarge(cap: CascadeRestoreService::MAX_ROWS);
		}

		return $rows;
	}//end rows()

	/**
	 * One row per object, action and property, without the root itself.
	 *
	 * @param list<AuditRecordInterface> $rows     The rows the delete wrote.
	 * @param string                     $rootUuid The deleted object.
	 *
	 * @return list<AuditRecordInterface> The distinct rows.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function distinct(array $rows, string $rootUuid): array {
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
	}//end distinct()

	/**
	 * The objects the rows name as they are now, deleted ones included, keyed by UUID.
	 *
	 * @param list<AuditRecordInterface> $rows     The rows the delete wrote.
	 * @param string                     $rootUuid The deleted object.
	 *
	 * @return array<string, ObjectEntity> What still exists.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function found(array $rows, string $rootUuid): array {
		$uuids = self::otherUuids(rows: $rows, rootUuid: $rootUuid);
		if ($uuids === []) {
			return [];
		}

		$found = [];
		foreach ($this->store->objects->findStoredAcrossAllMagicTablesIncludingDeleted(uuids: $uuids) as $object) {
			$found[(string)$object->getUuid()] = $object;
		}

		return $found;
	}//end found()

	/**
	 * The distinct UUIDs the rows name, in first-seen order, without blanks and the deleted object itself.
	 *
	 * @param list<AuditRecordInterface> $rows     The rows the delete wrote.
	 * @param string                     $rootUuid The deleted object.
	 *
	 * @return list<string> The UUIDs of the other objects.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private static function otherUuids(array $rows, string $rootUuid): array {
		$uuids = [];
		foreach ($rows as $row) {
			$uuid = (string)$row->getObjectUuid();
			if ($uuid !== '' && $uuid !== $rootUuid) {
				$uuids[$uuid] = true;
			}
		}

		return array_keys($uuids);
	}//end otherUuids()
}//end class
