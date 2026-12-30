<?php

/**
 * Tests for SurveyRespondent: the respondent's address and the survey register it is counted in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Survey\SurveyRecords;
use OCA\OpenRegister\Service\Survey\SurveyRespondent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SurveyRespondent::class)]
#[UsesClass(SurveyRecords::class)]
#[UsesClass(ObjectEntity::class)]
final class SurveyRespondentTest extends TestCase {

	/**
	 * The respondent keeps the register object and the address it was given, unchanged.
	 *
	 * @return void
	 */
	public function testItHoldsTheRegisterAndTheAddress(): void {
		$within = SurveyRecords::placeIn(register: '7');

		$respondent = new SurveyRespondent(within: $within, address: 'jan@example.org');

		$this->assertSame($within, $respondent->within);
		$this->assertSame('jan@example.org', $respondent->address);
	}//end testItHoldsTheRegisterAndTheAddress()
}//end class
