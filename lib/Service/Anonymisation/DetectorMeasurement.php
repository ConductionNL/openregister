<?php

/**
 * OpenRegister Anonymisation Detector Measurement
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  ValueObject
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * Which detector a {@see DetectorEvaluation} measured, and when: the backend
 * method, the detector version record it ran on, and the moment as ISO 8601.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */
final class DetectorMeasurement {

	/**
	 * Constructor.
	 *
	 * @param string               $method     The backend method that was measured.
	 * @param array<string, mixed> $detector   The detector version record it was measured on.
	 * @param string               $measuredAt When, as ISO 8601.
	 */
	public function __construct(
		public readonly string $method,
		public readonly array $detector,
		public readonly string $measuredAt,
	) {
	}//end __construct()
}//end class
