<?php
/**
 * SchemaGrantChangeRecorderInterface: records an applied schema authorization change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Service\AuthorizationChange;

/**
 * Records a change to a schema's authorization in the audit trail.
 *
 * Extended by \OCA\OpenRegister\Kernel\Contracts\Core\SchemaAccessChangeLogInterface; other
 * components type against this contract (ADR-013 Rule 1).
 */
interface SchemaGrantChangeRecorderInterface {

	/**
	 * Record a change to a schema's authorization.
	 *
	 * @param AuthorizationChange $change The schema and its old and new authorization.
	 *
	 * @return void
	 */
	public function recordSchemaChange(AuthorizationChange $change): void;
}//end interface
