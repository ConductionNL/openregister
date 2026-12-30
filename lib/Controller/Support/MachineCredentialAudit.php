<?php

/**
 * Records a machine credential change in the audit trail.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * Writes one audit row per issued or revoked machine credential; a failed write never undoes the change.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialAudit {

	/**
	 * Constructor.
	 *
	 * @param IUserSession                     $userSession The calling administrator.
	 * @param MachineCredentialPlatformServices $platform    Audit trail and logger.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly MachineCredentialPlatformServices $platform,
	) {
	}//end __construct()

	/**
	 * Record one change; an unexpected failure is logged and swallowed.
	 *
	 * @param string               $action  The audit action
	 * @param array<string, mixed> $changed What changed
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function record(string $action, array $changed): void {
		$row = $this->entry(action: $action, changed: $changed);
		try {
			(new AuditEntryRecorder(trail: $this->platform->trail, logger: $this->platform->logger))->record(
				entries: [$row],
				failure: '[MachineCredentialsController] Could not record a machine credential change; the change itself was made'
			);
		} catch (Throwable $unexpected) {
			$this->platform->logger->error(message: $unexpected->getMessage(), context: ['file' => __FILE__, 'line' => __LINE__]);
		}
	}//end record()

	/**
	 * The audit row for one change.
	 *
	 * @param string               $action  The audit action
	 * @param array<string, mixed> $changed What changed
	 *
	 * @return AuditEntry
	 */
	private function entry(string $action, array $changed): AuditEntry {
		$user = $this->userSession->getUser();
		return new AuditEntry(
			uuid: Uuid::v4()->toRfc4122(),
			change: new AuditChange(action: $action, changed: $changed, created: new DateTimeImmutable()),
			actor: new AuditActor(user: (string)$user?->getUID(), userName: (string)$user?->getDisplayName()),
		);
	}//end entry()
}//end class
