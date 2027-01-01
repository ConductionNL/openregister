<?php

/**
 * Whether a sub-flow's definition reads the run's payload.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * Answers whether a flow document mentions `payload` anywhere: in its trigger,
 * a step's configuration or an expression.
 *
 * The test is deliberately broad. A false "reads" only keeps today's behaviour
 * (the child gets the parent's payload copied), while a false "does not read"
 * would silently take data away from a child that needs it.
 *
 * @spec openspec/changes/flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
 */
final class SubFlowPayloadUse {

	/**
	 * A reference to payload as a whole word, in a key or a value.
	 */
	private const PATTERN = '/(?<![A-Za-z0-9_])payload(?![A-Za-z0-9_])/i';

	/**
	 * Whether the flow document reads `payload`.
	 *
	 * @param array<mixed> $flow The sub-flow's document.
	 *
	 * @return bool True when any key or string value mentions payload.
	 *
	 * @spec openspec/changes/flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
	 */
	public function reads(array $flow): bool {
		foreach ($flow as $key => $value) {
			if (is_string($key) === true && preg_match(self::PATTERN, $key) === 1) {
				return true;
			}

			if ($this->valueReads(value: $value) === true) {
				return true;
			}
		}

		return false;
	}//end reads()

	/**
	 * Whether one value of the document reads `payload`.
	 *
	 * @param mixed $value A key's value: a nested document, a string or a scalar.
	 *
	 * @return bool
	 */
	private function valueReads(mixed $value): bool {
		if (is_array($value) === true) {
			return $this->reads(flow: $value);
		}

		return is_string($value) === true && preg_match(self::PATTERN, $value) === 1;
	}//end valueReads()
}//end class
