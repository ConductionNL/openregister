<?php
/**
 * AuditFlowHop: the flow run step an audit entry happened in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The run, node and step of the flow that did what an audit entry records.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditFlowHop {

	/**
	 * Constructor.
	 *
	 * @param string|null $run  The flow run it happened in.
	 * @param string|null $node The node of that run.
	 * @param int|null    $step The step of that run.
	 */
	public function __construct(
		public readonly ?string $run,
		public readonly ?string $node,
		public readonly ?int $step,
	) {
	}//end __construct()
}//end class
