<?php

/**
 * OrganisationHaltEntries: the stored row of a new halt and the audit row of a halt act.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCP\IUserSession;
use Symfony\Component\Uid\Uuid;

/**
 * Builds what OrganisationHaltService stores and records: a fresh id, the moment, the actor.
 *
 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
 */
final class OrganisationHaltEntries {
	/**
	 * Set up the builder.
	 *
	 * @param IUserSession $session The signed-in user, the actor on the audit row.
	 *
	 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * A new halt for the request, engaged now by the actor.
	 *
	 * @param HaltRequest $request The trimmed request.
	 * @param string      $actor   The uid engaging it.
	 *
	 * @return array<string, string> The halt.
	 *
	 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
	 */
	public function newHalt(HaltRequest $request, string $actor): array {
		return [
			'id' => Uuid::v4()->toRfc4122(),
			'organisation' => $request->organisation,
			'app' => $request->app,
			'nodeTypePrefix' => $request->prefix(),
			'reason' => $request->reason,
			'engagedBy' => $actor,
			'engagedAt' => (new DateTime())->format(DateTimeInterface::ATOM),
		];
	}//end newHalt()

	/**
	 * The audit row of one halt act, by the signed-in user (or the system).
	 *
	 * @param string                $action  The action.
	 * @param array<string, string> $changed The halt.
	 *
	 * @return AuditEntry The row.
	 *
	 * @spec openspec/changes/organisation-capability-halt/specs/flow-engine/spec.md
	 */
	public function auditEntry(string $action, array $changed): AuditEntry {
		$user = $this->session->getUser();

		return new AuditEntry(
			uuid: Uuid::v4()->toRfc4122(),
			change: new AuditChange(action: $action, changed: $changed, created: new DateTimeImmutable()),
			actor: new AuditActor(user: $user?->getUID() ?? 'system', userName: $user?->getDisplayName() ?? 'System'),
		);
	}//end auditEntry()
}//end class
