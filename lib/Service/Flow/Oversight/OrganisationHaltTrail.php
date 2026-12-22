<?php

/**
 * Writes one row per engaged or released organisation halt on the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Oversight
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Oversight;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCP\IUserSession;
use Symfony\Component\Uid\Uuid;

/**
 * The history of organisation halts: who engaged or released which one, and when.
 *
 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
 */
final class OrganisationHaltTrail {
	/**
	 * Set up the trail.
	 *
	 * @param AuditEntryWriterInterface $audit   Where the history goes.
	 * @param IUserSession              $session Who is acting.
	 *
	 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly AuditEntryWriterInterface $audit,
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * Write one row for the act, attributed to the signed-in user (or 'system').
	 *
	 * @param string                $action  The action.
	 * @param array<string, string> $changed The halt.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
	 */
	public function record(string $action, array $changed): void {
		$user = $this->session->getUser();

		$this->audit->writeAuditEntries(
			entries: [
				new AuditEntry(
					uuid: Uuid::v4()->toRfc4122(),
					change: new AuditChange(action: $action, changed: $changed, created: new DateTimeImmutable()),
					actor: new AuditActor(user: $user?->getUID() ?? 'system', userName: $user?->getDisplayName() ?? 'System'),
				),
			]
		);
	}//end record()
}//end class
