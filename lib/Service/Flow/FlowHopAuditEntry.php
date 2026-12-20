<?php

/**
 * FlowHopAuditEntry: the audit entry FlowHopAudit writes for one hop.
 *
 * `changed` carries counts and identifiers only. A step's error text and items
 * can hold values from the run, and the audit trail is append-only; they stay
 * on the step row, which retention can prune.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-oversight/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditFlowAttributionInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop;
use Symfony\Component\Uid\UuidV4;

/**
 * Builds the audit entry for one hop: identifiers and counts, no run values.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-oversight/spec.md
 */
final class FlowHopAuditEntry {
	/**
	 * The audit entry for a hop.
	 *
	 * The writer inserts the entry as a pre-built row, so the flow attribution
	 * set here survives even under the ambient frame of a parent run's step.
	 *
	 * @param FlowRun     $run  The run.
	 * @param FlowRunStep $step The hop's step row.
	 *
	 * @return AuditEntry The entry.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-oversight/spec.md
	 */
	public function of(FlowRun $run, FlowRunStep $step): AuditEntry {
		return new AuditEntry(
			uuid: (new UuidV4())->toRfc4122(),
			change: new AuditChange(
				action: AuditFlowAttributionInterface::ACTION_HOP,
				changed: $this->summary(run: $run, step: $step),
				created: new DateTimeImmutable(),
			),
			actor: new AuditActor(
				user: ($run->getRunAs() ?? $run->getTriggeredBy() ?? 'system'),
				userName: ($run->getRunAs() ?? $run->getTriggeredBy() ?? 'System'),
			),
			flowHop: new AuditFlowHop(run: $run->getUuid(), node: $step->getNodeId(), step: $step->getSequence()),
		);
	}//end of()

	/**
	 * What the row says about the hop: identifiers and counts, no run values.
	 *
	 * @param FlowRun     $run  The run.
	 * @param FlowRunStep $step The hop's step row.
	 *
	 * @return array<string, mixed> The `changed` payload.
	 */
	private function summary(FlowRun $run, FlowRunStep $step): array {
		return array_filter(
			array_merge(
				[
					'flow' => $run->getFlowId(),
					'organisation' => $run->getOrganisation(),
					'subject' => $run->getSubjectUuid(),
				],
				self::stepFacts(step: $step)
			),
			static fn ($value): bool => $value !== null
		);
	}//end summary()

	/**
	 * What the hop's step says about itself: its node type, status, stream, duration, failure and counts.
	 *
	 * @param FlowRunStep $step The step.
	 *
	 * @return array<string, mixed> The facts, nulls included.
	 */
	private static function stepFacts(FlowRunStep $step): array {
		$output = (array)($step->getOutput() ?? []);

		return [
			'nodeType' => $step->getNodeType(),
			'status' => $step->getStatus(),
			'streamId' => $step->getStreamId(),
			'durationMs' => $step->getDurationMs(),
			'failed' => ($step->getError() !== null),
			'itemsIn' => ($output['itemsIn'] ?? null),
			'itemsOut' => ($output['itemsOut'] ?? null),
			'checkId' => ($output['checkId'] ?? null),
		];
	}//end stepFacts()
}//end class
