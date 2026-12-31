<?php

/**
 * The filters and limit of a read of survey rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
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

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

use OCA\OpenRegister\Service\Survey\SurveyRowsQuery;
use PHPUnit\Framework\TestCase;

/**
 * A read of survey rows keeps the filters and limit it was given, and the read
 * for one survey filters on that survey alone.
 */
final class SurveyRowsQueryTest extends TestCase {

	/**
	 * The constructor keeps the filters and the limit as given.
	 *
	 * @return void
	 */
	public function testKeepsTheFiltersAndLimitItWasGiven(): void {
		$query = new SurveyRowsQuery(filters: ['survey' => 's-1', 'status' => 'open'], limit: 25);

		$this->assertSame(expected: ['survey' => 's-1', 'status' => 'open'], actual: $query->filters);
		$this->assertSame(expected: 25, actual: $query->limit);
	}//end testKeepsTheFiltersAndLimitItWasGiven()

	/**
	 * The read for one survey filters on the survey's uuid and nothing else.
	 *
	 * @return void
	 */
	public function testForSurveyFiltersOnThatSurveyAlone(): void {
		$query = SurveyRowsQuery::forSurvey(surveyUuid: '0b6f3c1e-survey', limit: 100);

		$this->assertSame(expected: ['survey' => '0b6f3c1e-survey'], actual: $query->filters);
		$this->assertSame(expected: 100, actual: $query->limit);
	}//end testForSurveyFiltersOnThatSurveyAlone()

	/**
	 * Two surveys give two different reads; the limit is passed through unchanged.
	 *
	 * @return void
	 */
	public function testEachSurveyGetsItsOwnFilterAndTheLimitPassesThrough(): void {
		$first  = SurveyRowsQuery::forSurvey(surveyUuid: 'a', limit: 1);
		$second = SurveyRowsQuery::forSurvey(surveyUuid: 'b', limit: 0);

		$this->assertNotSame(expected: $first->filters, actual: $second->filters);
		$this->assertSame(expected: 1, actual: $first->limit);
		$this->assertSame(expected: 0, actual: $second->limit);
	}//end testEachSurveyGetsItsOwnFilterAndTheLimitPassesThrough()
}//end class
