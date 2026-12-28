<?php

/**
 * Where an advance writes besides the walk itself.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRunWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessRevealAuditInterface;

/**
 * The run store that keeps a run which cannot proceed, and the audit that
 * records, once per pass, that a run revealed audited values.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final readonly class FlowRunAdvanceRecording {

	/**
	 * Bundle the collaborators.
	 *
	 * @param FlowRunWriterInterface           $mapper       Persists a run that cannot proceed.
	 * @param ProcessRevealAuditInterface|null $processAudit Records, once per pass, that the run revealed audited values.
	 */
	public function __construct(
		public FlowRunWriterInterface $mapper,
		public ?ProcessRevealAuditInterface $processAudit = null,
	) {
	}//end __construct()
}//end class
