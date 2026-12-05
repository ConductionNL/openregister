<?php
/**
 * GrantHoldInterface: holds an authorization edit that adds a grant over the threshold.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Holds a register or schema authorization edit for a second administrator.
 *
 * The register and schema update paths (Core) ask; instance hardening
 * (Compliance) answers and binds its hold to this contract.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
interface GrantHoldInterface {

	/**
	 * Hold an authorization edit when it adds a grant over the threshold.
	 *
	 * @param Register|Schema      $target      The register or schema being edited.
	 * @param array<string, mixed> $document    The incoming document.
	 * @param string               $requestedBy The administrator making the edit.
	 *
	 * @return array<string, mixed>|null The held grant, or null when the edit may go on.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function hold(Register|Schema $target, array $document, string $requestedBy): ?array;
}//end interface
