<?php

/**
 * BackfillObjectIndexTest: the repair step fills the object index within a budget and says what it did.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\ObjectIndexBackfill;
use OCA\OpenRegister\Repair\BackfillObjectIndex;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Repair\BackfillObjectIndex::class)]
class BackfillObjectIndexTest extends TestCase {

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new BackfillObjectIndex($this->createMock(ObjectIndexBackfill::class));

		$this->assertSame('Fill the OpenRegister object index', $step->getName());
	}//end testName()

	/**
	 * A complete index does no work.
	 *
	 * @return void
	 */
	public function testCompleteIndexDoesNothing(): void {
		$backfill = $this->createMock(ObjectIndexBackfill::class);
		$backfill->method('isComplete')->willReturn(true);
		$backfill->expects($this->never())->method('run');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('The object index is complete; nothing to do.');

		(new BackfillObjectIndex($backfill))->run($output);
	}//end testCompleteIndexDoesNothing()

	/**
	 * A run within the 60 second budget reports its counts and whether the index is complete.
	 *
	 * @return void
	 */
	public function testRunReportsCountsAndCompletion(): void {
		$backfill = $this->createMock(ObjectIndexBackfill::class);
		$backfill->method('isComplete')->willReturn(false);
		$backfill->method('run')->with(60.0)->willReturnOnConsecutiveCalls(
			['rows' => 120, 'tables' => 3, 'complete' => true],
			['rows' => 5000, 'tables' => 9, 'complete' => false]
		);
		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});
		$step = new BackfillObjectIndex($backfill);

		$step->run($output);
		$step->run($output);

		$this->assertSame(
			[
				'Indexed 120 object(s) from 3 table(s). The index is complete.',
				'Indexed 5000 object(s) from 9 table(s). The background job finishes the rest; until then bare identifiers are found by scanning.',
			],
			$messages
		);
	}//end testRunReportsCountsAndCompletion()

	/**
	 * A failure warns and leaves the rest to the background job instead of failing the upgrade.
	 *
	 * @return void
	 */
	public function testFailureWarnsInsteadOfFailing(): void {
		$backfill = $this->createMock(ObjectIndexBackfill::class);
		$backfill->method('isComplete')->willThrowException(new RuntimeException('table locked'));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->once())->method('warning')
			->with('The object index could not be filled now (table locked); the background job retries.');

		(new BackfillObjectIndex($backfill))->run($output);
	}//end testFailureWarnsInsteadOfFailing()
}//end class
