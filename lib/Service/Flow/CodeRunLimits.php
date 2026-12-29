<?php

/**
 * CodeRunLimits: the time, memory and network limits of one code step call.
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
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The limits the code runner enforces on one call: its time, its memory and the hosts it may reach.
 *
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */
final class CodeRunLimits {
	/**
	 * Constructor.
	 *
	 * @param int                $timeoutMs The time limit of the call.
	 * @param int                $memoryMb  The memory limit of the call.
	 * @param array<int, string> $egress    The hosts the code may call; empty for none.
	 */
	public function __construct(
		public readonly int $timeoutMs,
		public readonly int $memoryMb,
		public readonly array $egress=[],
	) {
	}//end __construct()

	/**
	 * The limits as the runner's `POST /run` reads them.
	 *
	 * @return array{timeoutMs: int, memoryMb: int, egress: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	public function toArray(): array {
		return [
			'timeoutMs' => $this->timeoutMs,
			'memoryMb'  => $this->memoryMb,
			'egress'    => array_values($this->egress),
		];
	}//end toArray()
}//end class
