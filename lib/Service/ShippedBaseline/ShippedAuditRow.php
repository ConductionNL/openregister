<?php

/**
 * ShippedAuditRow: one audit trail row for an act of the shipped-configuration guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCP\IUser;
use Symfony\Component\Uid\Uuid;

/**
 * Builds the audit row for one act, by the signed-in user or else the system.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class ShippedAuditRow {

	/**
	 * The row builder for one actor.
	 *
	 * @param IUser|null $user The signed-in user, or null for the system.
	 */
	public function __construct(
		private readonly ?IUser $user,
	) {
	}//end __construct()

	/**
	 * One audit row for an act, not yet stored.
	 *
	 * @param string               $action  The audit action.
	 * @param array<string, mixed> $changed What the act changed.
	 *
	 * @return AuditTrail The row, not yet stored.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function of(string $action, array $changed): AuditTrail {
		$row = new AuditTrail();
		$row->setUuid(Uuid::v4()->toRfc4122());
		$row->setAction($action);
		$row->setUser($this->user?->getUID() ?? 'system');
		$row->setUserName($this->user?->getDisplayName() ?? 'System');
		$row->setChanged($changed);
		$row->setCreated(new DateTime());

		return $row;
	}//end of()
}//end class
