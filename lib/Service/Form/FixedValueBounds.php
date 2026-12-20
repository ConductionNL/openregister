<?php

/**
 * Whether a form field's fixed value breaks a length or range bound of its
 * destination property.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-the-validator-must-report-bounds-and-fixed-values-the-property-refuses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * The length and range bounds of a fixed value. Pure, no lookups.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-the-validator-must-report-bounds-and-fixed-values-the-property-refuses
 */
final class FixedValueBounds {

	/**
	 * Whether a fixed value breaks a length or range bound the property sets.
	 *
	 * A string is held to `minLength`/`maxLength` (in characters), a number to
	 * `minimum`/`maximum`. Any other value, or a bound that is not a number, is
	 * not judged here.
	 *
	 * @param mixed                $value    The fixed value.
	 * @param array<string, mixed> $property The schema property.
	 *
	 * @return bool True when the value lies outside a bound.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-the-validator-must-report-bounds-and-fixed-values-the-property-refuses
	 */
	public function isOutside(mixed $value, array $property): bool {
		if (is_string($value) === true) {
			return $this->breaks(measure: mb_strlen($value), bounds: [($property['minLength'] ?? null), ($property['maxLength'] ?? null)]);
		}

		if (is_int($value) === true || is_float($value) === true) {
			return $this->breaks(measure: $value, bounds: [($property['minimum'] ?? null), ($property['maximum'] ?? null)]);
		}

		return false;
	}//end isOutside()

	/**
	 * Whether a measure is below a numeric low bound or above a numeric high bound.
	 *
	 * @param int|float                 $measure The length or the number.
	 * @param array{0: mixed, 1: mixed} $bounds  The lower and upper bound; one that is not a number is ignored.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-the-validator-must-report-bounds-and-fixed-values-the-property-refuses
	 */
	private function breaks(int|float $measure, array $bounds): bool {
		[$low, $high] = $bounds;
		if (is_numeric($low) === true && $measure < (float) $low) {
			return true;
		}

		return is_numeric($high) === true && $measure > (float) $high;
	}//end breaks()
}//end class
