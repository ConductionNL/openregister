<?php

/**
 * What the instance declares about each hardening control: whether it exists,
 * its shipped baseline, and which way its value is compared with a floor.
 *
 * The declarations themselves stay in {@see HardeningPolicy::CONTROLS} and
 * {@see HardeningPolicy::REPORTED_CONTROLS}; this class answers questions
 * about them, so the guard, the report, the settings write path and the floors
 * endpoint read one answer without each going through the policy's storage.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

/**
 * Answers questions about the declared hardening controls.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md
 */
final class HardeningControlCatalogue {

	/**
	 * The shipped baseline for one control.
	 *
	 * @param string $control The control identifier.
	 *
	 * @return int The baseline, or 0 for a control with no declaration.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	public function baseline(string $control): int {
		if (isset(HardeningPolicy::CONTROLS[$control]) === true) {
			return HardeningPolicy::CONTROLS[$control][1];
		}

		if (isset(HardeningPolicy::REPORTED_CONTROLS[$control]) === true) {
			return HardeningPolicy::REPORTED_CONTROLS[$control][0];
		}

		return 0;

	}//end baseline()

	/**
	 * How a control's value is compared with its floor.
	 *
	 * @param string $control The control identifier.
	 *
	 * @return string `atLeast` or `atMost`.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	public function comparator(string $control): string {
		if (isset(HardeningPolicy::CONTROLS[$control]) === true) {
			return HardeningPolicy::CONTROLS[$control][2];
		}

		if (isset(HardeningPolicy::REPORTED_CONTROLS[$control]) === true) {
			return HardeningPolicy::REPORTED_CONTROLS[$control][1];
		}

		return 'atLeast';

	}//end comparator()

	/**
	 * Whether a control identifier is one this instance knows.
	 *
	 * An unknown identifier is refused rather than stored, because a floor on
	 * a control nothing reports is a floor nothing ever checks.
	 *
	 * @param string $control The control identifier.
	 *
	 * @return bool True when the control is declared.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	public function isKnown(string $control): bool {
		return (isset(HardeningPolicy::CONTROLS[$control]) === true || isset(HardeningPolicy::REPORTED_CONTROLS[$control]) === true);

	}//end isKnown()
}//end class
