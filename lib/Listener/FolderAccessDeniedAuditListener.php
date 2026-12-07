<?php

/**
 * OpenRegister FolderAccessDeniedAuditListener
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\FolderAccessDeniedEvent;
use OCA\OpenRegister\Service\File\FolderAccessDenial;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Puts a refused folder bind on the audit trail as one `folder_access_denied` row.
 *
 * Best-effort: a failed insert is logged as a warning and the refusal still
 * stands. The row is stored with the mapper's plain single-row insert, so it
 * does not go to the audit file sink.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderAccessDeniedAuditListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrailMapper Stores the audit row.
	 * @param LoggerInterface           $logger           Takes the warning when storing fails.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Store the denial's audit row.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function handle(Event $event): void {
		if ($event instanceof FolderAccessDeniedEvent === false) {
			return;
		}

		$denial = $event->getDenial();
		try {
			$this->auditTrailMapper->insert(entity: self::auditEntry(denial: $denial));
		} catch (Exception $e) {
			// Audit is best-effort: log a warning and let the denial proceed.
			$this->logger->warning(
				message: '[FolderManagementHandler] Failed to write folder_access_denied audit entry: '.$e->getMessage(),
				context: [
					'file'   => __FILE__,
					'line'   => __LINE__,
					'folder' => $denial->bind->folderId,
					'actor'  => $denial->actorUid(),
					'reason' => $denial->reason,
				]
			);
		}
	}//end handle()

	/**
	 * The `folder_access_denied` audit entry for a denial.
	 *
	 * Required NOT NULL columns on `oc_openregister_audit_trails`: `object`,
	 * `user_name`, `session`. The save was rejected before persistence, so
	 * `object = 0` is the sentinel for "no object persisted" (auto-increment
	 * ids start at 1); `user_name` is the actor; `session` is the empty string,
	 * since the uid is already in `user`. Setters take positional arguments:
	 * Entity setters route through __call, which ignores named arguments.
	 *
	 * @param FolderAccessDenial $denial The denial.
	 *
	 * @return AuditTrail The unsaved entry.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public static function auditEntry(FolderAccessDenial $denial): AuditTrail {
		$actorUid   = $denial->actorUid();
		$auditTrail = new AuditTrail();
		$auditTrail->setUuid(Uuid::v4()->toRfc4122());
		$auditTrail->setAction('folder_access_denied');
		$auditTrail->setUser($actorUid);
		$auditTrail->setObject(0);
		$auditTrail->setUserName($actorUid);
		$auditTrail->setSession('');
		$auditTrail->setCreated(new DateTime());
		$auditTrail->setChanged(
			[
				'folder' => $denial->bind->folderId,
				'reason' => $denial->reason,
			]
		);

		$objectEntity = $denial->bind->objectEntity;
		if ($objectEntity instanceof ObjectEntity === false) {
			return $auditTrail;
		}

		if ($objectEntity->getUuid() !== null) {
			$auditTrail->setObjectUuid($objectEntity->getUuid());
		}

		if ($objectEntity->getRegister() !== null) {
			$auditTrail->setRegister((int) $objectEntity->getRegister());
		}

		if ($objectEntity->getSchema() !== null) {
			$auditTrail->setSchema((int) $objectEntity->getSchema());
		}

		return $auditTrail;
	}//end auditEntry()
}//end class
