<?php

/**
 * OpenRegister ScalarText
 *
 * The text form of a primitive value: null is '', booleans are 'true' and 'false',
 * other scalars are cast. Shared by the visibleWhen comparison and the failed-rows CSV.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Turns a primitive into text; leaves anything else to the caller.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class ScalarText {

	/**
	 * The text form of a primitive, or null when the value is an array or an object.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null Its text, or null for a non-primitive.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public static function of(mixed $value): ?string {
		if ($value === null) {
			return '';
		}

		if (is_bool($value) === true) {
			return match ($value) {
				true => 'true',
				false => 'false',
			};
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return null;
	}//end of()
}//end class
