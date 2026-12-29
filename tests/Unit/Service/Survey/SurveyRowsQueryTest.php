<?php

/**
 * SurveyRowsQuery is the filter and limit that list one survey's answer rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

use OCA\OpenRegister\Service\Survey\SurveyRowsQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The query for a survey filters on that survey only and keeps the given limit.
 */
#[CoversClass(SurveyRowsQuery::class)]
final class SurveyRowsQueryTest extends TestCase
{
    /**
     * The query for a survey filters on its uuid alone and carries the limit.
     *
     * @return void
     */
    public function testTheQueryForASurveyFiltersOnThatSurvey(): void
    {
        $query = SurveyRowsQuery::forSurvey(surveyUuid: 'c0ffee00-0000-4000-8000-000000000001', limit: 250);

        $this->assertSame(['survey' => 'c0ffee00-0000-4000-8000-000000000001'], $query->filters);
        $this->assertSame(250, $query->limit);
    }//end testTheQueryForASurveyFiltersOnThatSurvey()

    /**
     * A query built directly keeps its filters and limit as given.
     *
     * @return void
     */
    public function testADirectQueryKeepsWhatItIsGiven(): void
    {
        $query = new SurveyRowsQuery(filters: ['survey' => 's', 'status' => 'done'], limit: 0);

        $this->assertSame(['survey' => 's', 'status' => 'done'], $query->filters);
        $this->assertSame(0, $query->limit);
    }//end testADirectQueryKeepsWhatItIsGiven()
}//end class
