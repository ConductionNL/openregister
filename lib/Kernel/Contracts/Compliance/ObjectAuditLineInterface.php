<?php
/**
 * ObjectAuditLineInterface: writes one audit line on an object, dated now.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Writes one audit line on an object.
 *
 * The audit trail (Compliance) builds the row, stamps the object's retention
 * expiry and inserts it; a caller outside Compliance (the schedule sync,
 * Processes) names only the object, the action, the actor and what changed.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
interface ObjectAuditLineInterface {

	/**
	 * Write one audit line on the object, by the given user, dated now.
	 *
	 * The line carries a new uuid, the object's id, uuid, register and schema,
	 * and the retention expiry the object's schema gives it. A database
	 * failure is thrown to the caller.
	 *
	 * @param ObjectEntity         $object  The object the line is on.
	 * @param string               $action  What happened.
	 * @param string               $user    The user the line names.
	 * @param array<string, mixed> $changed What changed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	public function recordObjectLine(ObjectEntity $object, string $action, string $user, array $changed): void;
}//end interface
