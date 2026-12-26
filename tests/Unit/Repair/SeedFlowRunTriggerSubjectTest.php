<?php

/**
 * Giving existing runs the one subject they can honestly be said to have declared.
 *
 * 🔴 A REPAIR STEP RUNS AT `occ upgrade` AND NOWHERE ELSE, and it warns without
 * failing. That combination is why it is tested here rather than trusted: a
 * repair that throws reports itself skipped and lets the upgrade go green
 * having done nothing, which is exactly how thirteen migrations once shipped
 * and never ran.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-run-subjects/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunUnseededSubjects;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Repair\SeedFlowRunTriggerSubject;
use OCA\OpenRegister\Service\Flow\FlowRunSubjects;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for {@see SeedFlowRunTriggerSubject}.
 *
 * @covers \OCA\OpenRegister\Repair\SeedFlowRunTriggerSubject
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunSubjects
 * @uses \OCA\OpenRegister\Db\FlowRun
 * @uses \OCA\OpenRegister\Db\FlowRunFilter
 * @uses \OCA\OpenRegister\Service\Flow\FlowSubjectClaim
 */
final class SeedFlowRunTriggerSubjectTest extends TestCase {

	/**
	 * Every run the mapper was asked to store.
	 *
	 * @var array<int, FlowRun>
	 */
	private array $stored = [];

	/**
	 * Everything the step printed to the upgrade output.
	 *
	 * @var array<int, string>
	 */
	private array $said = [];

	/**
	 * The (limit, offset) pairs the mapper was asked for.
	 *
	 * @var array<int, array<int, int>>
	 */
	private array $pages = [];

	/**
	 * The column lists the mapper was asked to select, one per page.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $columns = [];

	/**
	 * How many runs had been stored when each page was read.
	 *
	 * @var array<int, int>
	 */
	private array $storedBeforePage = [];

	/**
	 * The id the next run made by aRun() gets, ascending as the table's ids do.
	 *
	 * @var integer
	 */
	private int $nextId = 1;

	/**
	 * A run that fired on an object.
	 *
	 * @param string $uuid     The run uuid.
	 * @param string $subject  What it fired on, or '' for nothing.
	 * @param string $register The subject's register.
	 * @param string $schema   The subject's schema.
	 *
	 * @return FlowRun The run.
	 */
	private function aRun(string $uuid, string $subject, string $register = '', string $schema = ''): FlowRun {
		$run = new FlowRun();
		$run->setId($this->nextId++);
		$run->setUuid($uuid);
		$run->setSubjectUuid($subject);
		$run->setSubjectRegister($register);
		$run->setSubjectSchema($schema);

		return $run;
	}//end aRun()

	/**
	 * The step, over a mapper serving the given pages of runs.
	 *
	 * @param array<int, array<int, FlowRun>>|null $pages One entry per page the
	 *                                                    mapper should serve,
	 *                                                    or null when the
	 *                                                    container cannot
	 *                                                    resolve it at all.
	 *
	 * @return SeedFlowRunTriggerSubject The step.
	 */
	private function step(?array $pages): SeedFlowRunTriggerSubject {
		$container = $this->createMock(ContainerInterface::class);

		if ($pages === null) {
			$container->method('get')->willThrowException(new RuntimeException('no such table'));
		} else {
			$mapper = $this->createMock(FlowRunMapper::class);
			// ⚠️ THE PAGE IS THE CALL, AND THE KEY IS THE LAST ID SEEN. The
			// double serves its pages in order and records the id each page
			// was asked after, so a step that does not move the key on shows.
			$mapper->expects($this->never())->method('findAllRuns');
			$pending = $this->createMock(FlowRunUnseededSubjects::class);
			$pending->method('page')->willReturnCallback(
				function (int $afterId, int $limit, array $columns) use ($pages): array {
					$index = count($this->pages);
					$this->pages[] = [$limit, $afterId];
					$this->columns[] = $columns;
					$this->storedBeforePage[] = count($this->stored);

					return ($pages[$index] ?? []);
				}
			);
			$mapper->method('writeSubjects')->willReturnCallback(
				function (FlowRun $run): bool {
					$this->stored[] = $run;

					return true;
				}
			);
			// 🔴 NEVER update(): it re-fires a finished run's terminal event.
			$mapper->expects($this->never())->method('update');

			$container->method('get')->willReturnCallback(
				fn (string $id): object => ($id === FlowRunUnseededSubjects::class ? $pending : $mapper)
			);
		}

		return new SeedFlowRunTriggerSubject(
			$container,
			$this->createMock(LoggerInterface::class),
			new FlowRunSubjects()
		);
	}//end step()

	/**
	 * An upgrade output that records what it was told.
	 *
	 * ⚠️ NOT named `output()`: that is FINAL on PHPUnit's TestCase, and
	 * overriding it is a fatal error rather than a failing test — the same trap
	 * `run()` sets, one method along.
	 *
	 * @return IOutput The output.
	 */
	private function upgradeOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->said[] = $message;
			}
		);

		return $output;
	}//end upgradeOutput()

	/**
	 * The step has the name `occ upgrade` prints.
	 *
	 * @return void
	 */
	public function testTheStepIsNamed(): void {
		$this->assertNotSame('', $this->step([])->getName());
	}//end testTheStepIsNamed()

	/**
	 * 🔑 THE `trigger` ENTRY, FROM THE COLUMN THE RUN ALREADY CARRIED.
	 *
	 * That column records what the run actually fired on, so calling it the
	 * run's `trigger` subject states a fact rather than inventing one.
	 *
	 * @return void
	 */
	public function testARunThatFiredOnAnObjectGetsATriggerSubject(): void {
		$this->step([[$this->aRun('run-1', 'obj-1', '3', '7')]])->run($this->upgradeOutput());

		$this->assertCount(1, $this->stored);
		$subjects = $this->stored[0]->getSubjects();
		$this->assertSame('obj-1', $subjects['trigger']['uuid']);
		$this->assertSame('3', $subjects['trigger']['register']);
		$this->assertSame('7', $subjects['trigger']['schema']);
	}//end testARunThatFiredOnAnObjectGetsATriggerSubject()

	/**
	 * A run that fired on nothing is left alone.
	 *
	 * @return void
	 */
	public function testARunThatFiredOnNothingIsLeftAlone(): void {
		$this->step([[$this->aRun('run-1', '   ')]])->run($this->upgradeOutput());

		$this->assertSame([], $this->stored);
	}//end testARunThatFiredOnNothingIsLeftAlone()

	/**
	 * 🔴 A REPAIR MUST NOT OVERWRITE WHAT A FLOW AUTHOR SAID.
	 *
	 * A run that already declares a subject keeps it, even when the declared
	 * role is not `trigger` and the trigger column holds something else.
	 *
	 * @return void
	 */
	public function testARunThatAlreadyDeclaredSomethingIsNotTouched(): void {
		$run = $this->aRun('run-1', 'obj-1');
		$run->setSubjects(['case' => ['uuid' => 'obj-9']]);

		$this->step([[$run]])->run($this->upgradeOutput());

		$this->assertSame([], $this->stored);
	}//end testARunThatAlreadyDeclaredSomethingIsNotTouched()

	/**
	 * 🔴 EVERY PAGE, NOT THE FIRST ONE.
	 *
	 * A mapper's default limit would silently seed the first page and report
	 * success — the shape that left 119 of 219 flows unversioned once already.
	 *
	 * @return void
	 */
	public function testEveryPageIsSeededNotJustTheFirst(): void {
		$first = [];
		for ($i = 0; $i < 500; $i++) {
			$first[] = $this->aRun('run-' . $i, 'obj-' . $i);
		}

		$this->step([$first, [$this->aRun('run-500', 'obj-500')]])->run($this->upgradeOutput());

		$this->assertCount(501, $this->stored, 'the second page must be read too');
		$this->assertSame([[500, 0], [500, 500]], $this->pages);
	}//end testEveryPageIsSeededNotJustTheFirst()

	/**
	 * An instance seeded before reads one empty page and seeds nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 */
	public function testASeededInstanceReadsOneEmptyPageAndSeedsNothing(): void {
		$this->step([[]])->run($this->upgradeOutput());

		$this->assertSame([[500, 0]], $this->pages);
		$this->assertSame([], $this->stored);
		$this->assertStringContainsString('0 run(s)', $this->said[0]);
	}//end testASeededInstanceReadsOneEmptyPageAndSeedsNothing()

	/**
	 * The next page is asked after the last id of the page before, not at an offset.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 */
	public function testTheNextPageStartsAfterTheLastIdSeen(): void {
		$this->nextId = 1001;
		$first = [];
		for ($i = 0; $i < 500; $i++) {
			$first[] = $this->aRun('run-' . $i, 'obj-' . $i);
		}

		$this->step([$first, []])->run($this->upgradeOutput());

		$this->assertSame([[500, 0], [500, 1500]], $this->pages);
	}//end testTheNextPageStartsAfterTheLastIdSeen()

	/**
	 * 🔴 A PAGE IS SEEDED BEFORE THE NEXT ONE IS READ.
	 *
	 * Collecting every page first held the whole `flow_runs` table in memory
	 * and ran out of memory on a large instance before a single run was
	 * seeded. The first page's 500 runs must be stored before page two is asked for.
	 *
	 * @return void
	 */
	public function testAPageIsSeededBeforeTheNextIsRead(): void {
		$first = [];
		for ($i = 0; $i < 500; $i++) {
			$first[] = $this->aRun('run-' . $i, 'obj-' . $i);
		}

		$this->step([$first, [$this->aRun('run-500', 'obj-500')]])->run($this->upgradeOutput());

		$this->assertSame([0, 500], $this->storedBeforePage, 'page one must be seeded before page two is read');
	}//end testAPageIsSeededBeforeTheNextIsRead()

	/**
	 * 🔴 A RUN THAT CANNOT BE SEEDED IS REPORTED AND SKIPPED, NOT FATAL.
	 *
	 * One unreadable row must not abandon every row after it, and must not fail
	 * the upgrade.
	 *
	 * @return void
	 */
	public function testOneBadRunDoesNotStopTheRest(): void {
		$bad = $this->aRun('run-bad', 'obj-bad');
		// An empty role is refused by FlowRunSubjects, which is the throw this
		// step has to survive. Recording under the trigger role with an empty
		// uuid is the same refusal from the other side.
		$bad->setSubjectUuid('obj-bad');

		$mapperThrows = $this->createMock(FlowRunMapper::class);
		$pending = $this->createMock(FlowRunUnseededSubjects::class);
		$pending->method('page')->willReturn([$bad, $this->aRun('run-ok', 'obj-ok')]);
		$mapperThrows->method('writeSubjects')->willReturnCallback(
			function (FlowRun $run): bool {
				if ((string)$run->getUuid() === 'run-bad') {
					throw new RuntimeException('row is locked');
				}

				$this->stored[] = $run;

				return true;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => ($id === FlowRunUnseededSubjects::class ? $pending : $mapperThrows)
		);

		(new SeedFlowRunTriggerSubject($container, $this->createMock(LoggerInterface::class), new FlowRunSubjects()))
			->run($this->upgradeOutput());

		$this->assertCount(1, $this->stored, 'the run after the bad one is still seeded');
		$this->assertStringContainsString('1 could not be read', implode(' ', $this->said));
	}//end testOneBadRunDoesNotStopTheRest()

	/**
	 * 🔴 A MISSING TABLE SKIPS THE STEP, IT DOES NOT FAIL THE UPGRADE.
	 *
	 * This runs during install, when the tables may not exist yet.
	 *
	 * @return void
	 */
	public function testAnUnresolvableMapperSkipsInsteadOfFailing(): void {
		$this->step(null)->run($this->upgradeOutput());

		$this->assertSame([], $this->stored);
		$this->assertStringContainsString('skipped', implode(' ', $this->said));
	}//end testAnUnresolvableMapperSkipsInsteadOfFailing()

	/**
	 * The step reports what it did, so an upgrade log answers "did it run".
	 *
	 * @return void
	 */
	public function testItReportsHowManyItSeeded(): void {
		$this->step([[$this->aRun('run-1', 'obj-1'), $this->aRun('run-2', '')]])->run($this->upgradeOutput());

		$this->assertStringContainsString('1 run(s)', implode(' ', $this->said));
	}//end testItReportsHowManyItSeeded()

	/**
	 * Every page selects exactly the columns the step reads or writes.
	 *
	 * An exact list, so neither `*` nor a large JSON column (`log`, `context`, `items`, ...) can be added without this test going red.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-subjects/spec.md
	 */
	public function testPagesSelectExactlyTheColumnsTheStepNeeds(): void {
		$first = [];
		for ($i = 0; $i < 500; $i++) {
			$first[] = $this->aRun('run-' . $i, 'obj-' . $i);
		}

		$this->step([$first, []])->run($this->upgradeOutput());

		$this->assertCount(2, $this->columns, 'every page is read with an explicit column list');
		foreach ($this->columns as $columns) {
			$this->assertEqualsCanonicalizing(
				['id', 'uuid', 'subjects', 'subject_uuid', 'subject_register', 'subject_schema'],
				$columns
			);
		}
	}//end testPagesSelectExactlyTheColumnsTheStepNeeds()

	/**
	 * A run hydrated from those columns alone is written in `subjects` only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-subjects/spec.md
	 */
	public function testAPartialRunIsUpdatedInSubjectsOnly(): void {
		$run = FlowRun::fromRow(
			[
				'id' => 7,
				'uuid' => 'run-7',
				'subjects' => null,
				'subject_uuid' => 'obj-7',
				'subject_register' => '3',
				'subject_schema' => '9',
			]
		);

		$this->step([[$run]])->run($this->upgradeOutput());

		$this->assertCount(1, $this->stored);
		$this->assertSame(['subjects'], array_keys($this->stored[0]->getUpdatedFields()));
		$this->assertSame('obj-7', $this->stored[0]->getSubjects()['trigger']['uuid']);
	}//end testAPartialRunIsUpdatedInSubjectsOnly()
}//end class
