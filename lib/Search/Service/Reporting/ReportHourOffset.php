<?php

/**
 * OpenRegister ReportHourOffset
 *
 * Reads the hour offset a report condition may write after `NOW`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-report-condition-can-compare-against-the-render-moment-in-hours
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The hour offset after `NOW`, such as `- 6h` or `+2h`, and where parsing goes on.
 *
 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-report-condition-can-compare-against-the-render-moment-in-hours
 */
final class ReportHourOffset {

	/**
	 * The offset at a token position, and the position after it; 0 hours and the same position when no offset is there.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens   The condition's tokens.
	 * @param int                                     $position The position after `NOW`.
	 *
	 * @return array{0: int, 1: int} The offset in hours (negative for the past) and the next position.
	 *
	 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-report-condition-can-compare-against-the-render-moment-in-hours
	 */
	public static function read(array $tokens, int $position): array {
		$next = ($tokens[$position] ?? null);
		if ($next === null || $next[0] !== 'offset') {
			return [0, $position];
		}

		return [(int) preg_replace('/[\sh]/', '', $next[1]), ($position + 1)];
	}//end read()
}//end class
