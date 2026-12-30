<?php

/**
 * Direct tests for the run-log entries of a walk hop: FlowHop pinned/completed/failed entries and
 * FlowWalkHop::stopped()/suspended().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Exception\FlowStepRefusedException;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowLogItemCap;
use OCA\OpenRegister\Service\Flow\FlowStateDelta;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLogItemCap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateDelta::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSuspension::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowStepRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowWalkHopEntriesTest extends TestCase {

	private const MOMENT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}\+00:00$/';

	/**
	 * A pinned hop logs its counts, the owner's items as output, and no duration.
	 *
	 * @return void
	 */
	public function testPinnedEntry(): void {
		$pass        = $this->pass();
		$pass->items = [['a' => 1], ['a' => 2], ['a' => 3]];
		$entry       = $this->hop($pass, [['a' => 1]])->pinnedEntry();

		$this->assertMatchesRegularExpression(self::MOMENT, $entry['startedAt']);
		unset($entry['startedAt']);
		$this->assertSame(
			['transition' => 'beoordelen', 'type' => 'set', 'status' => 'pinned', 'itemsIn' => 1, 'itemsOut' => 3, 'durationMs' => 0],
			$entry
		);
	}

	/**
	 * A completed hop samples input and output (at most five, flagged truncated), records what it produced,
	 * and carries the step report, which it takes.
	 *
	 * @return void
	 */
	public function testCompletedEntrySamplesAndTakesTheReport(): void {
		$report = new FlowStepReport();
		$report->put('rows', 7);
		$pass          = $this->pass();
		$pass->context = [FlowStepReport::CONTEXT_KEY => $report];
		$in            = [['n' => 1], ['n' => 2]];
		$pass->items   = [['n' => 1], ['n' => 2], ['n' => 3], ['n' => 4], ['n' => 5], ['n' => 6]];

		$entry = $this->hop($pass, $in)->completedEntry();

		$this->assertSame('completed', $entry['status']);
		$this->assertSame('set', $entry['type']);
		$this->assertSame(2, $entry['itemsIn']);
		$this->assertSame(6, $entry['itemsOut']);
		$this->assertSame(['count' => 2, 'truncated' => false, 'items' => $in], $entry['input']);
		$this->assertSame(['count' => 6, 'truncated' => true, 'items' => array_slice($pass->items, 0, 5)], $entry['output']);
		$this->assertSame(FlowStateDelta::produced($in, $pass->items), $entry['produced']);
		$this->assertIsInt($entry['durationMs']);
		$this->assertGreaterThanOrEqual(0, $entry['durationMs']);
		$this->assertSame(['rows' => 7], $entry['report']);
		$this->assertSame([], $report->take());
	}

	/**
	 * A completed hop with an empty report or no report object leaves the report key out.
	 *
	 * @return void
	 */
	public function testCompletedEntryWithoutReportDetail(): void {
		$withEmpty          = $this->pass();
		$withEmpty->context = [FlowStepReport::CONTEXT_KEY => new FlowStepReport()];
		$foreign            = $this->pass();
		$foreign->context   = [FlowStepReport::CONTEXT_KEY => ['rows' => 1]];

		$this->assertArrayNotHasKey('report', $this->hop($withEmpty, [])->completedEntry());
		$this->assertArrayNotHasKey('report', $this->hop($foreign, [])->completedEntry());
	}

	/**
	 * One huge item (a fetched page) is traced as a marker on both sides, while the counts stay exact.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#scenario-a-fetched-page-is-traced-as-a-marker
	 *
	 * @return void
	 */
	public function testAPageSizedItemIsTracedAsAMarker(): void {
		$page        = ['json' => ['rows' => array_fill(start_index: 0, count: 1000, value: str_repeat(string: 'x', times: 900))]];
		$pass        = $this->pass();
		$pass->items = [$page];

		$entry = $this->hop($pass, [$page])->completedEntry();

		$this->assertSame(1, $entry['input']['count']);
		$this->assertTrue($entry['input']['items'][0]['json'][FlowLogItemCap::MARKER]);
		$this->assertTrue($entry['output']['items'][0]['json'][FlowLogItemCap::MARKER]);
		$size = strlen(string: (string)json_encode(value: $page, flags: (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
		$this->assertSame($size, $entry['input']['items'][0]['json']['bytes'], 'the marker names the input item\'s byte size');
		$this->assertSame($size, $entry['output']['items'][0]['json']['bytes'], 'the marker names the output item\'s byte size');
		$this->assertSame(1, $entry['output']['count']);
		$this->assertLessThan(2 * FlowLogItemCap::MAX_BYTES, strlen(string: (string)json_encode(value: $entry)));
	}

	/**
	 * A five-item output is not truncated.
	 *
	 * @return void
	 */
	public function testFiveItemsAreNotTruncated(): void {
		$pass        = $this->pass();
		$pass->items = [1, 2, 3, 4, 5];

		$this->assertFalse($this->hop($pass, [])->completedEntry()['output']['truncated']);
	}

	/**
	 * A failed hop logs the error message and the report.
	 *
	 * @return void
	 */
	public function testFailedEntry(): void {
		$report = new FlowStepReport();
		$report->put('sent', 0);
		$pass          = $this->pass();
		$pass->context = [FlowStepReport::CONTEXT_KEY => $report];

		$entry = $this->hop($pass, [])->failedEntry(new RuntimeException('SMTP weigert'));

		$this->assertSame('failed', $entry['status']);
		$this->assertSame('beoordelen', $entry['transition']);
		$this->assertSame('SMTP weigert', $entry['error']);
		$this->assertSame(['sent' => 0], $entry['report']);
		$this->assertArrayHasKey('durationMs', $entry);
	}

	/**
	 * A failed hop says what it received: the count and the same capped sample a completed hop keeps.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-records-what-each-node-received-returned-and-logged
	 *
	 * @return void
	 */
	public function testFailedEntrySaysWhatItReceived(): void {
		$in = [['n' => 1], ['n' => 2], ['n' => 3], ['n' => 4], ['n' => 5], ['n' => 6]];

		$entry = $this->hop($this->pass(), $in)->failedEntry(new RuntimeException('SMTP weigert'));

		$this->assertSame(6, $entry['itemsIn']);
		$this->assertSame(['count' => 6, 'truncated' => true, 'items' => array_slice($in, 0, 5)], $entry['input']);
		$this->assertArrayNotHasKey('output', $entry);
	}

	/**
	 * One failed entry carries all three: the input it received, no output, and the log lines the node wrote.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-failed-step-says-what-it-received
	 *
	 * @return void
	 */
	public function testAFailedEntryCarriesItsInputAndItsLogLines(): void {
		$report = new FlowStepReport();
		$report->line('info', 'connecting to smtp.example.test');
		$report->line('error', 'SMTP weigert: 550');
		$pass          = $this->pass();
		$pass->context = [FlowStepReport::CONTEXT_KEY => $report];
		$in            = [['to' => 'a@example.test'], ['to' => 'b@example.test']];

		$entry = $this->hop($pass, $in)->failedEntry(new RuntimeException('SMTP weigert'));

		$this->assertSame('failed', $entry['status']);
		$this->assertSame(['count' => 2, 'truncated' => false, 'items' => $in], $entry['input']);
		$this->assertArrayNotHasKey('output', $entry, 'a failed node produced no output');
		$this->assertArrayHasKey('report', $entry, 'the log lines the node wrote before failing are kept');
		$this->assertSame(
			['connecting to smtp.example.test', 'SMTP weigert: 550'],
			array_column($entry['report']['lines'], 'message')
		);
		$this->assertSame(['info', 'error'], array_column($entry['report']['lines'], 'level'));
	}

	/**
	 * A refusal with details keeps them on the failed entry, also when wrapped; a plain failure carries none.
	 *
	 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
	 *
	 * @return void
	 */
	public function testFailedEntryKeepsARefusalsDetails(): void {
		$details = ['blockers' => [['code' => 'lesson-licence-not-open', 'id' => 'l-1', 'name' => 'Les 1']]];
		$refusal = new FlowStepRefusedException('Deze cursus kan nog niet gedeeld worden.', $details);

		$entry   = $this->hop($this->pass(), [])->failedEntry($refusal);
		$wrapped = $this->hop($this->pass(), [])->failedEntry(new RuntimeException('Stap mislukt', 0, $refusal));
		$plain   = $this->hop($this->pass(), [])->failedEntry(new RuntimeException('SMTP weigert'));
		$empty   = $this->hop($this->pass(), [])->failedEntry(new FlowStepRefusedException('Geweigerd'));

		$this->assertSame('Deze cursus kan nog niet gedeeld worden.', $entry['error']);
		$this->assertSame($details, $entry['details']);
		$this->assertSame($details, $wrapped['details']);
		$this->assertArrayNotHasKey('details', $plain);
		$this->assertArrayNotHasKey('details', $empty);
	}

	/**
	 * A stop logs a stopped entry with reason and check id; the result is the pass's own with status stopped
	 * and no error.
	 *
	 * @return void
	 */
	public function testStoppedAddsTheEntryAndReturnsThePassResult(): void {
		$pass          = $this->pass();
		$pass->log     = [['transition' => 'eerder']];
		$pass->items   = [['x' => 1]];
		$pass->context = ['k' => 'v'];

		$result = $this->hop($pass, [])->stopped(new FlowStop('geen aanvraag', false, 'check-7'));

		$this->assertSame('stopped', $result['status']);
		$this->assertNull($result['error']);
		$this->assertSame(['k' => 'v'], $result['context']);
		$this->assertSame([['x' => 1]], $result['items']);
		$this->assertCount(2, $result['log']);
		$this->assertSame($pass->log, $result['log']);
		$entry = $result['log'][1];
		$this->assertSame('stopped', $entry['status']);
		$this->assertSame('set', $entry['type']);
		$this->assertSame('geen aanvraag', $entry['reason']);
		$this->assertSame('check-7', $entry['checkId']);
		$this->assertArrayHasKey('durationMs', $entry);
	}

	/**
	 * An error stop fails the run and carries its message as the error.
	 *
	 * @return void
	 */
	public function testErrorStopFailsTheRun(): void {
		$result = $this->hop($this->pass(), [])->stopped(new FlowStop('kapot', true));

		$this->assertSame('failed', $result['status']);
		$this->assertSame('kapot', $result['error']);
		$this->assertNull($result['log'][0]['checkId']);
	}

	/**
	 * A suspension logs a short entry and returns the hop's input items and the resume moment.
	 *
	 * @return void
	 */
	public function testSuspendedReturnsTheInputItemsAndResumeMoment(): void {
		$pass          = $this->pass();
		$pass->items   = [['uit' => 1]];
		$pass->context = ['k' => 'v'];
		$resumeAt      = new DateTime('2026-12-07T09:00:00+00:00');

		$result = $this->hop($pass, [['in' => 1]])->suspended(new FlowSuspension($resumeAt, 'wacht op termijn'));

		$this->assertSame('suspended', $result['status']);
		$this->assertSame([['in' => 1]], $result['items']);
		$this->assertSame(['k' => 'v'], $result['context']);
		$this->assertSame($resumeAt, $result['resumeAt']);
		$this->assertCount(1, $result['log']);
		$this->assertSame($pass->log, $result['log']);
		$this->assertMatchesRegularExpression(self::MOMENT, $result['log'][0]['startedAt']);
		unset($result['log'][0]['startedAt']);
		$this->assertSame(['transition' => 'beoordelen', 'status' => 'suspended', 'reason' => 'wacht op termijn'], $result['log'][0]);
	}

	/**
	 * A walk pass over a mocked workflow and dispatcher.
	 *
	 * @return FlowWalkPass
	 */
	private function pass(): FlowWalkPass {
		return new FlowWalkPass(['id' => 'f-1'], $this->createMock(Workflow::class), (object)[], $this->createMock(FlowStepDispatcher::class));
	}

	/**
	 * A hop over the `beoordelen` transition of a `set` step.
	 *
	 * @param FlowWalkPass       $pass    The pass.
	 * @param array<int, mixed>  $itemsIn The hop's input items.
	 *
	 * @return FlowWalkHop
	 */
	private function hop(FlowWalkPass $pass, array $itemsIn): FlowWalkHop {
		return new FlowWalkHop($pass, new FlowHopPlan(new Transition('beoordelen', 'a', 'b'), ['type' => 'set'], $itemsIn));
	}
}
