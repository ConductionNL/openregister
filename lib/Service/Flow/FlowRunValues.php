<?php

/**
 * Pure values of a flow run: a stream's id and a stored marking's shape.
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
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The stream id of a path within a run, and a stored marking as `place => tokens`.
 *
 * Pure functions over their arguments. The commit path, the stream walk and
 * the marking store must reach the same id and the same marking, so they read
 * both here; the stream walk needs an id before any stream row exists.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
 */
final class FlowRunValues {
	/**
	 * A deterministic stream id for a path within a run.
	 *
	 * @param string $runUuid The run.
	 * @param string $path The ordinal path.
	 *
	 * @return string The stream id.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-the-run-log-must-be-ordered-by-branch-never-by-completion
	 */
	public static function streamIdFor(string $runUuid, string $path): string {
		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		return substr(sha1($runUuid . '|' . $path), 0, 32);
	}//end streamIdFor()

	/**
	 * A stored marking as `place => tokens`.
	 *
	 * @param mixed $places The raw value.
	 *
	 * @return array<string, int> The normalised marking.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
	 */
	public static function normaliseMarking(mixed $places): array {
		if (is_array($places) === false) {
			return [];
		}

		$normalised = [];
		foreach ($places as $key => $value) {
			if (is_int($key) === true) {
				$normalised[(string)$value] = 1;
				continue;
			}

			$normalised[(string)$key] = max(1, (int)$value);
		}

		return $normalised;
	}//end normaliseMarking()
}//end class
