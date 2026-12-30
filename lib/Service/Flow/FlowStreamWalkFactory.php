<?php

/**
 * Builds the stream walk of a flow-run pass from the run's stream persistence.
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
 * @spec openspec/specs/flow-parallel-streams/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The stream walk of one pass: its parts, a fresh claim owner and the flow's stream cap.
 *
 * Split from {@see FlowRunService}, which only asks for the walk; assembling
 * it needs the claim, commit and stream stores and the limit types, none of
 * which the run service otherwise touches.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md
 */
final class FlowStreamWalkFactory {

	/**
	 * Constructor.
	 *
	 * @param FlowRunStreamStores $streams The stream persistence; any part may be null in a test-built service.
	 */
	public function __construct(
		private readonly FlowRunStreamStores $streams,
	) {
	}//end __construct()

	/**
	 * The stream collaborator for a persisted run, or null when the three
	 * parts are not wired (a test-constructed service) — the engine then
	 * walks a single in-memory stream exactly as before.
	 *
	 * @param FlowRunPass            $pass    The run about to be walked and its resolved flow document (for a per-flow stream cap).
	 * @param FlowStreamAdvance|null $advance The one stream an in-request advance is restricted to, and its budget; null for the whole run, unbounded.
	 *
	 * @return FlowStreamWalk|null The collaborator.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function walkFor(FlowRunPass $pass, ?FlowStreamAdvance $advance): ?FlowStreamWalk {
		$streams = $this->streams;
		if ($this->hasStreamParts(streams: $streams) === false) {
			return null;
		}

		return new FlowStreamWalk(
			run: $pass->run,
			parts: new FlowStreamWalkParts(claims: $streams->claims, commit: $streams->commit, streamMapper: $streams->streamMapper),
			limits: $this->streamLimits(pass: $pass, advance: $advance)
		);
	}//end walkFor()

	/**
	 * The limits of one stream walk: a fresh claim owner, the flow's stream cap and,
	 * for an in-request advance, the one stream and its budget.
	 *
	 * @param FlowRunPass            $pass    The run and its resolved flow document.
	 * @param FlowStreamAdvance|null $advance The stream an advance is restricted to; null for the whole run.
	 *
	 * @return FlowStreamWalkLimits The limits.
	 */
	private function streamLimits(FlowRunPass $pass, ?FlowStreamAdvance $advance): FlowStreamWalkLimits {
		return new FlowStreamWalkLimits(
			owner: (new FlowPassOwnerToken())->mint(),
			runCap: $this->streamCap(flow: $pass->flow),
			onlyStream: $advance?->streamId,
			budget: $advance?->firings()
		);
	}//end streamLimits()

	/**
	 * Whether every collaborator a stream walk needs was wired.
	 *
	 * @param FlowRunStreamStores $streams The stream rows, the place claims and the commit.
	 *
	 * @return bool True when the stream mapper, the place claims and the commit are present.
	 *
	 * @phpstan-assert-if-true !null $streams->streamMapper
	 * @phpstan-assert-if-true !null $streams->claims
	 * @phpstan-assert-if-true !null $streams->commit
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function hasStreamParts(FlowRunStreamStores $streams): bool {
		return $streams->streamMapper !== null && $streams->claims !== null && $streams->commit !== null;
	}//end hasStreamParts()

	/**
	 * The run-wide stream cap the flow declares under `limits.streams`, or null.
	 *
	 * @param array<string, mixed> $flow The flow document.
	 *
	 * @return int|null The cap.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	private function streamCap(array $flow): ?int {
		$limits = (array)($flow['limits'] ?? []);
		if (array_key_exists('streams', $limits) === true) {
			return (int)$limits['streams'];
		}

		return null;
	}//end streamCap()
}//end class
