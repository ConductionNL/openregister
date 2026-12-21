<?php

/**
 * Whether a stored run executed for real or as a dry run.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-is-a-stored-inspectable-run-req-fesr-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The mode is set once, in the run's context when it is queued, and read back
 * from there by the engine and by the API.
 */
final class FlowRunMode {
	/**
	 * The run context key that holds the mode.
	 */
	public const CONTEXT_KEY = 'mode';

	/**
	 * A run that performs every step.
	 */
	public const RUN = 'run';

	/**
	 * A run that performs only the steps that read, and simulates the writers.
	 */
	public const DRY_RUN = 'dry-run';

	/**
	 * The mode a run context declares.
	 *
	 * @param array|null $context The run context.
	 *
	 * @return string `run` or `dry-run`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-is-a-stored-inspectable-run-req-fesr-003
	 */
	public function of(?array $context): string {
		if (($context[self::CONTEXT_KEY] ?? null) === self::DRY_RUN) {
			return self::DRY_RUN;
		}

		return self::RUN;
	}//end of()
}//end class
