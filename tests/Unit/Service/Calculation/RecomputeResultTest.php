<?php

/**
 * The counts of one recompute, built directly or from a finished rematerialise run.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Command\RematerialiseRun;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\RecomputeResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @covers \OCA\OpenRegister\Service\Calculation\RecomputeResult
 *
 * @uses \OCA\OpenRegister\Command\RematerialiseRun
 * @uses \OCA\OpenRegister\Db\RegisterSchema
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RecomputeResultTest extends TestCase {

	public function testTheEndpointAnswerCarriesTheCountsAndTheFailedRows(): void {
		$failed = [['id' => 'u-1', 'reason' => RecomputeResult::REASON_FORBIDDEN]];

		$this->assertSame(
			['touched' => 3, 'unchanged' => 2, 'failed' => $failed],
			(new RecomputeResult(touched: 3, unchanged: 2, failed: $failed))->toArray()
		);
	}//end testTheEndpointAnswerCarriesTheCountsAndTheFailedRows()

	public function testAFinishedRunGivesItsCountsAndEachFailureWithItsReason(): void {
		$output = new BufferedOutput();
		$run    = new RematerialiseRun(table: new RegisterSchema(register: new Register(), schema: new Schema()), output: $output);
		$run->touched   = 4;
		$run->unchanged = 1;
		$run->fail(id: 'u-1', reason: RecomputeResult::REASON_NOT_FOUND);
		$run->fail(id: 'u-2', reason: RecomputeResult::REASON_SAVE, message: 'u-2 did not save');

		$result = RecomputeResult::fromRun(run: $run);

		$this->assertSame(4, $result->touched);
		$this->assertSame(1, $result->unchanged);
		$this->assertSame(
			[['id' => 'u-1', 'reason' => 'not_found'], ['id' => 'u-2', 'reason' => 'save']],
			$result->failed
		);
		$this->assertSame("u-2 did not save\n", $output->fetch());
	}//end testAFinishedRunGivesItsCountsAndEachFailureWithItsReason()

	public function testTheReasonsAreTheStableCodesTheEndpointDocuments(): void {
		$this->assertSame(
			['forbidden', 'not_found', 'aggregate', 'calculation', 'save'],
			[
				RecomputeResult::REASON_FORBIDDEN,
				RecomputeResult::REASON_NOT_FOUND,
				RecomputeResult::REASON_AGGREGATE,
				RecomputeResult::REASON_CALCULATION,
				RecomputeResult::REASON_SAVE,
			]
		);
	}//end testTheReasonsAreTheStableCodesTheEndpointDocuments()
}//end class
