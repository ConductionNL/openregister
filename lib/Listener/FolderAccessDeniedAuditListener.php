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
use OCA\OpenRegister\Event\FolderAccessDeniedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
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
	 * @param AuditRowInsertInterface $auditTrailMapper Stores the audit row.
	 * @param LoggerInterface         $logger           Takes the warning when storing fails.
	 */
	public function __construct(
		private readonly AuditRowInsertInterface $auditTrailMapper,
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
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof FolderAccessDeniedEvent === false) {
			return;
		}

		try {
			$this->auditTrailMapper->insert(entity: self::auditEntry(denial: $event));
		} catch (Exception $e) {
			// Audit is best-effort: log a warning and let the denial proceed.
			$this->warnUnaudited(denial: $event, error: $e);
		}
	}//end handle()

	/**
	 * Log a denial whose audit row could not be written.
	 *
	 * @param FolderAccessDeniedEvent $denial The denial.
	 * @param Exception               $error  Why the write failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	private function warnUnaudited(FolderAccessDeniedEvent $denial, Exception $error): void {
		$this->logger->warning(
			message: '[FolderManagementHandler] Failed to write folder_access_denied audit entry: '.$error->getMessage(),
			context: [
				'file'   => __FILE__,
				'line'   => __LINE__,
				'folder' => $denial->folderId,
				'actor'  => $denial->actorUid,
				'reason' => $denial->reason,
			]
		);
	}//end warnUnaudited()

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
	 * @param FolderAccessDeniedEvent $denial The denial.
	 *
	 * @return AuditTrail The unsaved entry.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public static function auditEntry(FolderAccessDeniedEvent $denial): AuditTrail {
		$auditTrail = new AuditTrail();
		$auditTrail->setUuid(Uuid::v4()->toRfc4122());
		$auditTrail->setAction('folder_access_denied');
		$auditTrail->setUser($denial->actorUid);
		$auditTrail->setObject(0);
		$auditTrail->setUserName($denial->actorUid);
		$auditTrail->setSession('');
		$auditTrail->setCreated(new DateTime());
		$auditTrail->setChanged(['folder' => $denial->folderId, 'reason' => $denial->reason]);

		return self::withScope(auditTrail: $auditTrail, denial: $denial);
	}//end auditEntry()

	/**
	 * The entry with the denied object's uuid, register and schema set, each
	 * only when the denial names it, so an unnamed one keeps the column default.
	 *
	 * @param AuditTrail              $auditTrail The entry being built.
	 * @param FolderAccessDeniedEvent $denial     The denial.
	 *
	 * @return AuditTrail The same entry.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	private static function withScope(AuditTrail $auditTrail, FolderAccessDeniedEvent $denial): AuditTrail {
		if ($denial->objectUuid !== null) {
			$auditTrail->setObjectUuid($denial->objectUuid);
		}

		if ($denial->register !== null) {
			$auditTrail->setRegister($denial->register);
		}

		if ($denial->schema !== null) {
			$auditTrail->setSchema($denial->schema);
		}

		return $auditTrail;
	}//end withScope()
}//end class
