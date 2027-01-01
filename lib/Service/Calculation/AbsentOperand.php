<?php

/**
 * The first property a calculation reads that the object does not hold.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-rule-evaluation-records-the-operand-that-decided-it-req-reo-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * Names the operand a calculation could not read.
 *
 * A calculation that comes out empty because a property it reads is absent did
 * not compute anything: it reports `no_match` naming that operand, and the
 * stored value is kept rather than overwritten with null. Trial and save ask
 * the same question here, so a trial never promises a write the save would not
 * make (coordinator decision, 7 Dec 2026).
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-rule-evaluation-records-the-operand-that-decided-it-req-reo-002
 */
final class AbsentOperand {

	/**
	 * The first of the named properties the payload does not hold, or null when it holds them all.
	 *
	 * A property is absent when its key is missing or its value is null; a dotted
	 * name (`parent.field`) is followed into nested arrays.
	 *
	 * @param array<string, mixed> $payload The object's data as the calculation reads it.
	 * @param array<int, string>   $names   The properties the expression reads, in reading order.
	 *
	 * @return string|null The property name, as the author wrote it.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-rule-evaluation-records-the-operand-that-decided-it-req-reo-002
	 */
	public function firstIn(array $payload, array $names): ?string {
		foreach ($names as $name) {
			if ($this->valueAt(payload: $payload, name: $name) === null) {
				return $name;
			}
		}

		return null;
	}//end firstIn()

	/**
	 * The value a property name reads, null when it is not there.
	 *
	 * @param array<string, mixed> $payload The object's data.
	 * @param string               $name    The property, possibly dotted.
	 *
	 * @return mixed The value.
	 */
	private function valueAt(array $payload, string $name): mixed {
		$value = $payload;
		foreach (explode('.', $name) as $step) {
			if (is_array($value) === false || array_key_exists($step, $value) === false) {
				return null;
			}

			$value = $value[$step];
		}

		return $value;
	}//end valueAt()
}//end class
