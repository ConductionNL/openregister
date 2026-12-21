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
 * The one dry-run flag of a flow run: `context['mode'] === 'dry-run'`.
 *
 * Both dry runs set it: a stored dry run (`dryRun: true` on the test-run
 * endpoint) and a payload or object dry run. A node, in any app, reads it from
 * its FlowNodeCall context with `(new FlowRunMode())->isDryRun($call->context)`
 * and never from a key of its own. The older `dryRun: true` context key that a
 * payload dry run also carries is read as the same flag.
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
	 * The older context key a payload dry run set; read as the same flag.
	 */
	public const LEGACY_KEY = 'dryRun';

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
		if (($context[self::CONTEXT_KEY] ?? null) === self::DRY_RUN || ($context[self::LEGACY_KEY] ?? null) === true) {
			return self::DRY_RUN;
		}

		return self::RUN;
	}//end of()

	/**
	 * Whether a run context, or a node call's context, belongs to a dry run.
	 *
	 * @param array|null $context The run context or `FlowNodeCall::$context`.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-node-reads-one-dry-run-flag-req-fesr-004
	 */
	public function isDryRun(?array $context): bool {
		return $this->of(context: $context) === self::DRY_RUN;
	}//end isDryRun()
}//end class
