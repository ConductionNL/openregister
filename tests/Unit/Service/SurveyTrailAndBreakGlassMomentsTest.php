<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of three small rules: SurveyRules raises a survey's version
 * only once answers exist, SearchTrailStatistics derives with/without
 * result counts and a two-decimal success rate (0 without searches), and a
 * BreakGlassTake holds from its take moment up to, not including, its end.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\BreakGlassMoments;
use OCA\OpenRegister\Service\Rbac\BreakGlassTake;
use OCA\OpenRegister\Service\SearchTrailStatistics;
use OCA\OpenRegister\Service\Survey\SurveyRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Survey\SurveyRules::class)]
#[CoversClass(\OCA\OpenRegister\Service\SearchTrailStatistics::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\BreakGlassTake::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassMoments::class)]
final class SurveyTrailAndBreakGlassMomentsTest extends TestCase {

	public function testASurveyVersionRisesOnlyOnceAnswersExist(): void {
		$rules = new SurveyRules();
		$this->assertFalse($rules->editRaisesVersion(0));
		$this->assertTrue($rules->editRaisesVersion(1));
		$this->assertSame(3, $rules->versionAfterEdit(['version' => 3], 0));
		$this->assertSame(4, $rules->versionAfterEdit(['version' => 3], 2));
		$this->assertSame(1, $rules->versionAfterEdit([], 0));
		$this->assertSame(2, $rules->versionAfterEdit([], 1));
	}//end testASurveyVersionRisesOnlyOnceAnswersExist()

	public function testOutcomeRatesFromTheSearchCounts(): void {
		$statistics = new SearchTrailStatistics();
		$this->assertSame(
			['total_searches' => 3, 'non_empty_searches' => 2, 'searches_with_results' => 2, 'searches_without_results' => 1, 'success_rate' => 66.67],
			$statistics->withOutcomeRates(['total_searches' => 3, 'non_empty_searches' => 2])
		);
		$this->assertSame(0, $statistics->withOutcomeRates(['total_searches' => 0, 'non_empty_searches' => 0])['success_rate']);
		$this->assertSame(100.0, $statistics->withOutcomeRates(['total_searches' => 4, 'non_empty_searches' => 4])['success_rate']);
	}//end testOutcomeRatesFromTheSearchCounts()

	public function testABreakGlassTakeHoldsFromItsTakeUpToItsEnd(): void {
		$take = new BreakGlassTake('anna', ['read', 'update'], new BreakGlassMoments(takenAt: 100, until: 200, chainStart: 100));
		$this->assertFalse($take->holdsAt(99));
		$this->assertTrue($take->holdsAt(100));
		$this->assertTrue($take->holdsAt(199));
		$this->assertFalse($take->holdsAt(200));

		$this->assertTrue($take->grantsAt('update', 150));
		$this->assertFalse($take->grantsAt('delete', 150));
		$this->assertFalse($take->grantsAt('read', 200));
		$this->assertFalse($take->grantsAt('Read', 150));
	}//end testABreakGlassTakeHoldsFromItsTakeUpToItsEnd()
}//end class
