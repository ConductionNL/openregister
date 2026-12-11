<?php

/**
 * Core port: run an internal process and record its reveals once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Rbac\RevealingProcess;

/**
 * What a caller outside Core asks of the process reveal audit (core.md section 3.2).
 *
 * Implemented by Service/Rbac/ProcessRevealAudit; bound in CoreServiceBindings.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ProcessRevealAuditInterface {

	/**
	 * Run the operation as the named process, and record its reveals as one entry.
	 *
	 * @param RevealingProcess $run       The process identity and its run.
	 * @param callable         $operation The work.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
	 */
	public function run(RevealingProcess $run, callable $operation): mixed;
}//end interface
