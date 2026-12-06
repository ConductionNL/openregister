<?php

/**
 * Unit tests for RebuildObjectIndexCommand.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Command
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

namespace OCA\OpenRegister\Tests\Unit\Command;
use DateTimeImmutable;

use OCA\OpenRegister\Command\RebuildObjectIndexCommand;
use OCA\OpenRegister\Db\ObjectIndexBackfill;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `occ openregister:object-index:rebuild` runs the backfill to the end without a
 * budget, continues from the cursor unless told to restart, and exits 1 naming
 * the tables it could not copy.
 */
class RebuildObjectIndexCommandTest extends TestCase {

	/** @var ObjectIndexBackfill&MockObject */
	private ObjectIndexBackfill $backfill;

	/**
	 * The command, wrapped in a tester.
	 *
	 * @var CommandTester
	 */
	private CommandTester $tester;

	/**
	 * Set up the command over a mocked backfill.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->backfill = $this->createMock(originalClassName: ObjectIndexBackfill::class);
		$this->tester   = new CommandTester(new RebuildObjectIndexCommand(backfill: $this->backfill));
	}//end setUp()

	/**
	 * The command carries its occ name and the restart option.
	 *
	 * @return void
	 */
	public function testItIsNamedAndOffersRestart(): void {
		$command = new RebuildObjectIndexCommand(backfill: $this->backfill);

		$this->assertSame(expected: 'openregister:object-index:rebuild', actual: $command->getName());
		$this->assertTrue(condition: $command->getDefinition()->hasOption('restart'));
	}//end testItIsNamedAndOffersRestart()

	/**
	 * A complete run continues from the cursor with no budget, reports its counts and exits 0.
	 *
	 * @return void
	 */
	public function testACompleteRunContinuesWithoutABudgetAndExitsZero(): void {
		$this->backfill->expects($this->once())
			->method('run')
			->with(null, false, $this->isType(type: 'callable'))
			->willReturn(['rows' => 120, 'tables' => 3, 'complete' => true, 'failed' => []]);

		$exit = $this->tester->execute([]);

		$this->assertSame(expected: 0, actual: $exit);
		$this->assertStringContainsString(needle: 'Indexed 120 object(s) from 3 table(s).', haystack: $this->tester->getDisplay());
		$this->assertStringContainsString(needle: 'The object index is complete.', haystack: $this->tester->getDisplay());
	}//end testACompleteRunContinuesWithoutABudgetAndExitsZero()

	/**
	 * The restart option copies every table again.
	 *
	 * @return void
	 */
	public function testRestartCopiesEveryTableAgain(): void {
		$this->backfill->expects($this->once())
			->method('run')
			->with(null, true, $this->isType(type: 'callable'))
			->willReturn(['rows' => 0, 'tables' => 0, 'complete' => true, 'failed' => []]);

		$this->assertSame(expected: 0, actual: $this->tester->execute(['--restart' => true]));
	}//end testRestartCopiesEveryTableAgain()

	/**
	 * An incomplete run names the tables it could not copy and exits 1.
	 *
	 * @return void
	 */
	public function testAnIncompleteRunNamesTheFailedTablesAndExitsOne(): void {
		$this->backfill->method('run')->willReturn(
			['rows' => 40, 'tables' => 2, 'complete' => false, 'failed' => ['oc_openregister_table_5_7', 'oc_openregister_table_5_9']]
		);

		$exit = $this->tester->execute([]);

		$this->assertSame(expected: 1, actual: $exit);
		$this->assertStringContainsString(
			needle: 'Not complete; these tables could not be copied: oc_openregister_table_5_7, oc_openregister_table_5_9',
			haystack: $this->tester->getDisplay()
		);
		$this->assertStringNotContainsString(needle: 'The object index is complete.', haystack: $this->tester->getDisplay());
	}//end testAnIncompleteRunNamesTheFailedTablesAndExitsOne()

	/**
	 * Per-table progress is written only in verbose mode.
	 *
	 * @return void
	 */
	public function testProgressPerTableShowsInVerboseModeOnly(): void {
		$this->backfill->method('run')->willReturnCallback(
			static function (?float $budgetSeconds, bool $restart, callable $progress): array {
				$progress('oc_openregister_table_5_7', 80);
				return ['rows' => 80, 'tables' => 1, 'complete' => true, 'failed' => []];
			}
		);

		$this->tester->execute([]);
		$this->assertStringNotContainsString(needle: 'oc_openregister_table_5_7: 80', haystack: $this->tester->getDisplay());

		$this->tester->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);
		$this->assertStringContainsString(needle: 'oc_openregister_table_5_7: 80', haystack: $this->tester->getDisplay());
	}//end testProgressPerTableShowsInVerboseModeOnly()
}//end class
