<?php

/**
 * What to read from a sibling schema: the filters and the most rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

/**
 * The filters of a read of survey rows and the most rows it returns.
 *
 * @spec openspec/specs/survey-object/spec.md
 */
final class SurveyRowsQuery {

	/**
	 * Describe a read.
	 *
	 * @param array<string, string> $filters The filters.
	 * @param int                   $limit   The most rows to read.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $filters,
		public readonly int $limit,
	) {
	}//end __construct()

	/**
	 * The read of the rows that name one survey.
	 *
	 * @param string $surveyUuid The survey.
	 * @param int    $limit      The most rows to read.
	 *
	 * @return self
	 */
	public static function forSurvey(string $surveyUuid, int $limit): self {
		return new self(filters: ['survey' => $surveyUuid], limit: $limit);
	}//end forSurvey()
}//end class
