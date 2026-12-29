<?php

/**
 * OpenRegister FlowStreamStatusProjection
 *
 * The run status its streams project, before claims are considered, and the
 * earliest moment a parked stream wakes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;

/**
 * Projects a run's status from its streams: queued, suspended, or the severest terminal.
 *
 * Pure: it reads only the streams it is given. {@see FlowRunCommit} applies
 * the claims on top and writes the result inside its transaction.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
 */
final class FlowStreamStatusProjection {
	/**
	 * Severity order for the terminal projection: the most severe wins.
	 */
	private const SEVERITY = [
		FlowRun::STATUS_FAILED => 4,
		FlowRun::STATUS_DEAD_LETTER => 3,
		FlowRun::STATUS_STOPPED => 2,
		FlowRun::STATUS_COMPLETED => 1,
	];

	/**
	 * The projection without claims: queued, suspended, or the severest terminal.
	 *
	 * @param array<int, FlowStream> $streams The run's streams.
	 * @param bool                   $enabled Whether any transition is enabled.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function status(array $streams, bool $enabled): string {
		if ($enabled === true) {
			return FlowRun::STATUS_QUEUED;
		}

		foreach ($streams as $stream) {
			if ($stream->getStatus() === FlowRun::STATUS_SUSPENDED) {
				return FlowRun::STATUS_SUSPENDED;
			}
		}

		return $this->severestTerminal(streams: $streams);
	}//end status()

	/**
	 * The MIN over the NON-NULL wake times of the parked streams; null when
	 * every parked stream waits on a signal.
	 *
	 * @param array<int, FlowStream> $streams The run's streams.
	 *
	 * @return DateTime|null
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function earliestWake(array $streams): DateTime|null {
		$earliest = null;
		foreach ($streams as $stream) {
			$wake = $this->parkedWake(stream: $stream);
			if ($wake !== null && ($earliest === null || $wake < $earliest)) {
				$earliest = $wake;
			}
		}

		return $earliest;
	}//end earliestWake()

	/**
	 * The wake time of a parked stream; null for a stream that is not parked or waits on a signal.
	 *
	 * @param FlowStream $stream The stream.
	 *
	 * @return DateTime|null
	 */
	private function parkedWake(FlowStream $stream): DateTime|null {
		if ($stream->getStatus() !== FlowRun::STATUS_SUSPENDED) {
			return null;
		}

		return $stream->getResumeAt();
	}//end parkedWake()

	/**
	 * The most severe terminal status among the streams; completed when none is terminal.
	 *
	 * @param array<int, FlowStream> $streams The run's streams.
	 *
	 * @return string
	 */
	private function severestTerminal(array $streams): string {
		$severest = null;
		foreach ($streams as $stream) {
			if ($stream->isTerminal() === true && $this->outranks(status: (string)$stream->getStatus(), current: $severest) === true) {
				$severest = (string)$stream->getStatus();
			}
		}

		return $severest ?? FlowRun::STATUS_COMPLETED;
	}//end severestTerminal()

	/**
	 * Whether a status is more severe than the current one; any status outranks none.
	 *
	 * @param string      $status  The candidate status.
	 * @param string|null $current The most severe status so far, or null.
	 *
	 * @return bool
	 */
	private function outranks(string $status, ?string $current): bool {
		if ($current === null) {
			return true;
		}

		return (self::SEVERITY[$status] ?? 0) > (self::SEVERITY[$current] ?? 0);
	}//end outranks()
}//end class
