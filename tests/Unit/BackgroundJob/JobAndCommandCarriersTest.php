<?php

/**
 * The calculation recompute queue and eight small carriers of background
 * jobs, commands and listeners that only their callers exercised
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\OpenRegister\BackgroundJob\CalculationRecomputeJob;
use OCA\OpenRegister\BackgroundJob\CalculationRecomputeQueue;
use OCA\OpenRegister\BackgroundJob\CalendarLinkBackfillRun;
use OCA\OpenRegister\BackgroundJob\ProcessingLogPrune;
use OCA\OpenRegister\BackgroundJob\Support\ViewAlertCheck;
use OCA\OpenRegister\Command\DedupeRegistersRun;
use OCA\OpenRegister\Command\LeafMatch;
use OCA\OpenRegister\Command\PruneRetiredSchemasRun;
use OCA\OpenRegister\Command\RetiredSchemaRow;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\Support\StateFieldVersion;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Service\SchemaTeardownOverride;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;

/**
 * Each class tested on its own rather than through the job, command or
 * listener that builds it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class JobAndCommandCarriersTest extends TestCase {

	/**
	 * A recompute not yet queued is added once and reported as queued.
	 *
	 * @return void
	 */
	public function testANewRecomputeIsQueued(): void {
		$argument = ['schema' => 4, 'register' => 2];
		$jobList  = $this->createMock(IJobList::class);
		$jobList->expects($this->once())->method('has')->with(CalculationRecomputeJob::class, $argument)->willReturn(false);
		$jobList->expects($this->once())->method('add')->with(CalculationRecomputeJob::class, $argument);

		$this->assertTrue((new CalculationRecomputeQueue($jobList))->queue($argument));
	}//end testANewRecomputeIsQueued()

	/**
	 * A recompute already waiting is not queued a second time.
	 *
	 * @return void
	 */
	public function testAWaitingRecomputeIsNotQueuedAgain(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('has')->willReturn(true);
		$jobList->expects($this->never())->method('add');

		$this->assertFalse((new CalculationRecomputeQueue($jobList))->queue(['schema' => 4]));
	}//end testAWaitingRecomputeIsNotQueuedAgain()

	/**
	 * A processing-log prune records its retention, cutoff and count.
	 *
	 * @return void
	 */
	public function testAPruneRecordsWhatItDid(): void {
		$prune = new ProcessingLogPrune('P1Y', new DateTime('2025-12-05T00:00:00+00:00'), 12);

		$this->assertSame(
			['retention' => 'P1Y', 'before' => '2025-12-05T00:00:00+00:00', 'deleted' => 12],
			$prune->recorded()
		);
	}//end testAPruneRecordsWhatItDid()

	/**
	 * A leaf match reads its uuid from its fields, empty when absent.
	 *
	 * @return void
	 */
	public function testALeafMatchReadsItsUuid(): void {
		$match = new LeafMatch(['uuid' => 'a1b2', 'naam' => 'x'], ['id' => 3]);

		$this->assertSame('a1b2', $match->uuid());
		$this->assertSame(['id' => 3], $match->target);
		$this->assertSame('', (new LeafMatch([], null))->uuid());
	}//end testALeafMatchReadsItsUuid()

	/**
	 * The run objects start every counter at zero and keep what they were
	 * built with.
	 *
	 * @return void
	 */
	public function testRunObjectsStartAtZero(): void {
		$backfill = new CalendarLinkBackfillRun();
		$dedupe   = new DedupeRegistersRun(dryRun: true, force: false);
		$override = new SchemaTeardownOverride();
		$prune    = new PruneRetiredSchemasRun('opencatalogi', false, true, $override);

		$this->assertSame([0, 0], [$backfill->inserted, $backfill->skipped]);
		$this->assertSame([0, 0, 0], [$dedupe->duplicateGroups, $dedupe->deleted, $dedupe->keptNonEmpty]);
		$this->assertTrue($dedupe->dryRun);
		$this->assertFalse($dedupe->force);
		$this->assertSame([0, 0, 0, 0], [$prune->pruned, $prune->skipped, $prune->missing, $prune->notUnlinked]);
		$this->assertSame('opencatalogi', $prune->appId);
		$this->assertSame($override, $prune->override);
	}//end testRunObjectsStartAtZero()

	/**
	 * A view-alert check starts with no alert, no owner and a zero count.
	 *
	 * @return void
	 */
	public function testAViewAlertCheckStartsEmpty(): void {
		$view  = new View();
		$now   = new DateTime('2026-12-05T10:00:00Z');
		$check = new ViewAlertCheck($view, $now);

		$this->assertNull($check->alert);
		$this->assertNull($check->owner);
		$this->assertSame(0, $check->count);
		$this->assertSame($view, $check->view);
		$this->assertSame($now, $check->now);
	}//end testAViewAlertCheckStartsEmpty()

	/**
	 * A retired-schema row and a state-field version keep what they carry.
	 *
	 * @return void
	 */
	public function testCarriersKeepWhatTheyCarry(): void {
		$schema  = new Schema();
		$row     = new RetiredSchemaRow($schema, 'oude-zaak', 3);
		$version = new StateFieldVersion(['status' => 'open'], 'open');

		$this->assertSame($schema, $row->schema);
		$this->assertSame('oude-zaak', $row->slug);
		$this->assertSame(3, $row->objectCount);
		$this->assertSame(['status' => 'open'], $version->data);
		$this->assertSame('open', $version->state);
		$this->assertNull((new StateFieldVersion([], null))->state);
	}//end testCarriersKeepWhatTheyCarry()
}//end class
