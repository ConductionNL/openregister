<?php

/**
 * OpenRegister MachineCredentialAudit
 *
 * Records a machine credential change in the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Service\Rbac\AuditEntryRecorder;
use OCP\IUserSession;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Writes an issued or revoked machine credential to the audit trail, with the
 * signed-in administrator as actor. A failing trail never undoes the change.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialAudit {

	/**
	 * Constructor.
	 *
	 * @param IUserSession               $userSession The acting administrator.
	 * @param MachineCredentialsServices $services    The platform's trail and logger.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly MachineCredentialsServices $services,
	) {
	}//end __construct()

	/**
	 * Record one change; a failure is logged, never thrown.
	 *
	 * @param string               $action  The audit action.
	 * @param array<string, mixed> $changed What changed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function record(string $action, array $changed): void {
		$row = $this->auditEntry(action: $action, changed: $changed);
		try {
			(new AuditEntryRecorder(trail: $this->services->platform->trail, logger: $this->services->platform->logger))->record(
				entries: [$row],
				failure: '[MachineCredentialsController] Could not record a machine credential change; the change itself was made'
			);
		} catch (Throwable $unexpected) {
			$this->services->platform->logger->error(message: $unexpected->getMessage(), context: ['file' => __FILE__, 'line' => __LINE__]);
		}
	}//end record()

	/**
	 * The audit row for a change by the signed-in user.
	 *
	 * @param string               $action  The audit action.
	 * @param array<string, mixed> $changed What changed.
	 *
	 * @return AuditEntry The row.
	 */
	private function auditEntry(string $action, array $changed): AuditEntry {
		$user = $this->userSession->getUser();

		return new AuditEntry(
			uuid: Uuid::v4()->toRfc4122(),
			change: new AuditChange(action: $action, changed: $changed, created: new DateTimeImmutable()),
			actor: new AuditActor(user: (string)$user?->getUID(), userName: (string)$user?->getDisplayName()),
		);
	}//end auditEntry()
}//end class
