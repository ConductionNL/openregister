<?php

/**
 * A recompute result reports what a re-materialise run touched, left alone and failed.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Command\RematerialiseRun;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\RecomputeResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class RecomputeResultTest extends TestCase {

	private function rematerialise(): RematerialiseRun {
		return new RematerialiseRun(new RegisterSchema(new Register(), new Schema()), new BufferedOutput());
	}

	public function testAResultTakesTheCountsAndFailuresOfARun(): void {
		$run            = $this->rematerialise();
		$run->touched   = 3;
		$run->unchanged = 5;
		$run->fail('obj-1', RecomputeResult::REASON_SAVE);
		$run->fail('obj-2', RecomputeResult::REASON_CALCULATION);

		$result = RecomputeResult::fromRun($run);

		$this->assertSame(3, $result->touched);
		$this->assertSame(5, $result->unchanged);
		$this->assertSame(
			[['id' => 'obj-1', 'reason' => 'save'], ['id' => 'obj-2', 'reason' => 'calculation']],
			$result->failed
		);
	}

	public function testAnUntouchedRunGivesAnEmptyResult(): void {
		$result = RecomputeResult::fromRun($this->rematerialise());

		$this->assertSame(['touched' => 0, 'unchanged' => 0, 'failed' => []], $result->toArray());
	}

	public function testTheArrayHoldsTheThreeFigures(): void {
		$result = new RecomputeResult(2, 7, [['id' => 'x', 'reason' => RecomputeResult::REASON_FORBIDDEN]]);

		$this->assertSame(
			['touched' => 2, 'unchanged' => 7, 'failed' => [['id' => 'x', 'reason' => 'forbidden']]],
			$result->toArray()
		);
	}

	public function testTheFailureReasonsAreTheDocumentedNames(): void {
		$this->assertSame('forbidden', RecomputeResult::REASON_FORBIDDEN);
		$this->assertSame('not_found', RecomputeResult::REASON_NOT_FOUND);
		$this->assertSame('aggregate', RecomputeResult::REASON_AGGREGATE);
		$this->assertSame('calculation', RecomputeResult::REASON_CALCULATION);
		$this->assertSame('save', RecomputeResult::REASON_SAVE);
	}
}
