<?php

/**
 * Tool Hint Classifier.
 *
 * Reads a tool descriptor's declared hint keys (`scope`, `destructiveHint`,
 * `readOnlyHint`) for ToolGrantResolver's write/destructive classification.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-declared-hint-overrides-a-conflicting-verb-suffix
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Capability;

/**
 * Classifies a descriptor from its declared hint keys only; null when it sets none.
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-declared-hint-overrides-a-conflicting-verb-suffix
 */
final class ToolHintClassifier {

	/**
	 * Classify a descriptor from its declared hint keys only — `scope` first
	 * (closed vocabulary), then `destructiveHint`, then `readOnlyHint`; the
	 * first key the descriptor actually sets wins.
	 *
	 * @param array<string,mixed> $descriptor The catalog descriptor.
	 *
	 * @return bool|null `true`/`false` when a hint key is present and usable,
	 *                   `null` when the descriptor sets none of them (caller
	 *                   falls back to the verb-suffix/fail-closed rules).
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-declared-hint-overrides-a-conflicting-verb-suffix
	 */
	public function classify(array $descriptor): ?bool {
		$fromScope = $this->scopeVerdict(descriptor: $descriptor);
		if ($fromScope !== null) {
			return $fromScope;
		}

		$destructive = $this->boolHint(descriptor: $descriptor, key: 'destructiveHint');
		if ($destructive !== null) {
			return ($destructive === true);
		}

		$readOnly = $this->boolHint(descriptor: $descriptor, key: 'readOnlyHint');
		if ($readOnly !== null) {
			return ($readOnly === false);
		}

		return null;
	}//end classify()

	/**
	 * Classify from the descriptor's `scope` alone: a write verb is a write, any
	 * other string is not; null when `scope` is absent or not a string.
	 *
	 * @param array<string,mixed> $descriptor The catalog descriptor.
	 *
	 * @return bool|null
	 */
	private function scopeVerdict(array $descriptor): ?bool {
		if (isset($descriptor['scope']) === true && is_string($descriptor['scope']) === true) {
			return in_array($descriptor['scope'], ToolGrantResolver::WRITE_VERBS, true);
		}

		return null;
	}//end scopeVerdict()

	/**
	 * A boolean hint the descriptor sets, or null when the key is absent or not a bool.
	 *
	 * @param array<string,mixed> $descriptor The catalog descriptor.
	 * @param string              $key        The hint key.
	 *
	 * @return bool|null
	 */
	private function boolHint(array $descriptor, string $key): ?bool {
		if (array_key_exists($key, $descriptor) === false || is_bool($descriptor[$key]) === false) {
			return null;
		}

		return $descriptor[$key];
	}//end boolHint()
}//end class
