<?php

/**
 * example-set:install: the daily-refresh line and the optional parts a run skipped.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-be-refreshed-every-day
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\ExampleSetInstallCommand;
use OCA\OpenRegister\Command\ExampleSetInstallExtras;
use OCA\OpenRegister\Command\ExampleSetInstallServices;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDailyMarksInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `--daily` / `--no-daily` mark the set and name the daily sets; optional parts a check or an install skipped are named.
 */
class ExampleSetInstallCommandDailyAndOptionalTest extends TestCase {

	/**
	 * A daily-marks double that keeps what it was told.
	 *
	 * @var ExampleSetDailyMarksInterface
	 */
	private ExampleSetDailyMarksInterface $daily;

	/**
	 * The calls `mark()` received, as [set, daily].
	 *
	 * @var array<int, array{0: string, 1: bool}>
	 */
	public array $marks = [];

	/**
	 * The installer double.
	 *
	 * @var ExampleSetInstallerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private ExampleSetInstallerInterface $installer;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$test        = $this;
		$this->daily = new class($test) implements ExampleSetDailyMarksInterface {
			/**
			 * The marked sets.
			 *
			 * @var array<int, string>
			 */
			private array $marked = [];

			/**
			 * Keep the test to record calls on.
			 *
			 * @param ExampleSetInstallCommandDailyAndOptionalTest $test The test.
			 */
			public function __construct(private readonly ExampleSetInstallCommandDailyAndOptionalTest $test) {
			}

			/**
			 * The marked sets.
			 *
			 * @return array<int, string>
			 */
			public function sets(): array {
				return $this->marked;
			}

			/**
			 * Mark or unmark.
			 *
			 * @param string $set   The set.
			 * @param bool   $daily Whether to mark.
			 *
			 * @return void
			 */
			public function mark(string $set, bool $daily): void {
				$this->test->marks[] = [$set, $daily];
				$this->marked        = array_values(array_diff($this->marked, [$set]));
				if ($daily === true) {
					$this->marked[] = $set;
				}
			}
		};
		$this->installer = $this->createMock(ExampleSetInstallerInterface::class);
	}//end setUp()

	/**
	 * The command over a catalogue that knows one set.
	 *
	 * @return CommandTester
	 */
	private function tester(): CommandTester {
		$catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$catalogue->method('gather')->willReturn(['set' => 'demo', 'title' => 'Demo', 'fragments' => [['app' => 'openregister']], 'skipped' => []]);

		return new CommandTester(new ExampleSetInstallCommand(services: new ExampleSetInstallServices(catalogue: $catalogue, installer: $this->installer), extras: new ExampleSetInstallExtras(daily: $this->daily)));
	}//end tester()

	/**
	 * An install report with nothing outstanding, plus the given extra keys.
	 *
	 * @param array<string, mixed> $extra Keys to add.
	 *
	 * @return array<string, mixed>
	 */
	private static function report(array $extra=[]): array {
		return array_merge(
			['refusals' => [], 'ok' => true, 'types' => [], 'files' => 0, 'left' => [], 'dropped' => [], 'missing' => [], 'lost' => [], 'passwords' => []],
			$extra
		);
	}//end report()

	/**
	 * `--daily` marks the set and names it as the one refreshed daily.
	 *
	 * @return void
	 */
	public function testDailyMarksTheSetAndNamesTheDailySets(): void {
		$this->installer->method('install')->willReturn(self::report());
		$tester = $this->tester();

		$this->assertSame(0, $tester->execute(['set' => 'demo', '--daily' => true]));
		$this->assertSame([['demo', true]], $this->marks);
		$this->assertStringContainsString('Daily refresh: demo', $tester->getDisplay());
	}//end testDailyMarksTheSetAndNamesTheDailySets()

	/**
	 * `--no-daily` unmarks the set; with no set left marked the line says none.
	 *
	 * @return void
	 */
	public function testNoDailyUnmarksAndSaysNoneWhenNoSetIsLeft(): void {
		$this->installer->method('install')->willReturn(self::report());
		$tester = $this->tester();

		$this->assertSame(0, $tester->execute(['set' => 'demo', '--no-daily' => true]));
		$this->assertSame([['demo', false]], $this->marks);
		$this->assertStringContainsString('Daily refresh: none', $tester->getDisplay());
	}//end testNoDailyUnmarksAndSaysNoneWhenNoSetIsLeft()

	/**
	 * Without either option nothing is marked and no daily line is printed.
	 *
	 * @return void
	 */
	public function testWithoutADailyOptionNothingIsMarked(): void {
		$this->installer->method('install')->willReturn(self::report());
		$tester = $this->tester();

		$this->assertSame(0, $tester->execute(['set' => 'demo']));
		$this->assertSame([], $this->marks);
		$this->assertStringNotContainsString('Daily refresh', $tester->getDisplay());
	}//end testWithoutADailyOptionNothingIsMarked()

	/**
	 * A check names each optional part it skipped, and still passes.
	 *
	 * @return void
	 */
	public function testACheckNamesTheOptionalPartsItSkipped(): void {
		$this->installer->expects($this->never())->method('install');
		$this->installer->method('check')->willReturn(
			['registers' => [], 'checked' => [], 'checkedChanges' => [], 'refusals' => [], 'skipped' => ['deck cards: deck is not enabled']]
		);
		$tester = $this->tester();

		$this->assertSame(0, $tester->execute(['set' => 'demo', '--check' => true]));
		$this->assertStringContainsString('Skipped (optional): deck cards: deck is not enabled', $tester->getDisplay());
	}//end testACheckNamesTheOptionalPartsItSkipped()

	/**
	 * An install names each optional part it skipped, and is still complete.
	 *
	 * @return void
	 */
	public function testAnInstallNamesTheOptionalPartsItSkipped(): void {
		$this->installer->method('install')->willReturn(self::report(['skipped' => ['calendar: no calendar app']]));
		$tester = $this->tester();

		$this->assertSame(0, $tester->execute(['set' => 'demo']));
		$display = $tester->getDisplay();
		$this->assertStringContainsString('Skipped (optional): calendar: no calendar app', $display);
		$this->assertStringContainsString('Every declared account, group and object is on this instance.', $display);
	}//end testAnInstallNamesTheOptionalPartsItSkipped()
}//end class
