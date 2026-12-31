<?php

/**
 * RuleEvaluationTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\RuleRunSummary
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\RuleRunSummary;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\RuleRunSummary\RuleEvaluation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rule evaluation is an error only when it carries a non-empty error.
 */
#[CoversClass(\OCA\OpenRegister\Db\RuleRunSummary\RuleEvaluation::class)]
class RuleEvaluationTest extends TestCase {

	public function testAnEvaluationWithAnErrorIsAnError(): void {
		$evaluation = new RuleEvaluation(verdict: 'error', moment: new DateTime('2026-12-28T10:00:00+00:00'), error: 'Timed out');

		$this->assertTrue($evaluation->isError());
		$this->assertSame('error', $evaluation->verdict);
	}//end testAnEvaluationWithAnErrorIsAnError()

	public function testAnEvaluationWithoutAnErrorIsNone(): void {
		$moment = new DateTime('2026-12-28T10:00:00+00:00');

		$this->assertFalse((new RuleEvaluation(verdict: 'pass', moment: $moment))->isError());
		$this->assertFalse((new RuleEvaluation(verdict: 'fail', moment: $moment, error: ''))->isError());
	}//end testAnEvaluationWithoutAnErrorIsNone()
}//end class
