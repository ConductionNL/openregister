<?php

/**
 * Tests for the write outcome vocabulary and the run summary.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunMode;
use OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use PHPUnit\Framework\TestCase;

/**
 * Items carry `_write`, steps report `outcomes`, a run rolls them up.
 */
class FlowWriteOutcomesTest extends TestCase {

	public function testItemsAreCountedPerOutcomeAndAKeptUpdateCountsTwice(): void {
		$outcomes = new FlowWriteOutcomes();
		$items = [
			FlowItems::item(json: ['_write' => $outcomes->record(outcome: 'created', uuid: 'a')]),
			FlowItems::item(json: ['_write' => $outcomes->kept(record: $outcomes->record(outcome: 'updated', uuid: 'b'))]),
			FlowItems::item(json: ['_write' => $outcomes->record(outcome: 'unchanged', uuid: 'c')]),
			FlowItems::item(json: ['_write' => $outcomes->withError(record: $outcomes->record(outcome: 'failed'), error: 'no')]),
			FlowItems::item(json: ['plain' => true]),
		];

		self::assertSame(
			['created' => 1, 'updated' => 1, 'unchanged' => 1, 'kept' => 1, 'deleted' => 0, 'skipped' => 0, 'failed' => 1],
			$outcomes->countItems(items: $items)
		);
	}//end testItemsAreCountedPerOutcomeAndAKeptUpdateCountsTwice()

	public function testARunSumsTheStepOutcomesInTotalAndPerStep(): void {
		$log = [
			['transition' => 'read', 'type' => 'openregister.object-read', 'status' => 'completed'],
			['transition' => 'write', 'type' => 'openregister.object-write', 'report' => ['outcomes' => ['created' => 2, 'unchanged' => 3]]],
			['transition' => 'write', 'type' => 'openregister.object-write', 'report' => ['outcomes' => ['created' => 1, 'updated' => 1]]],
			['transition' => 'leads', 'type' => 'openregister.object-write', 'report' => ['outcomes' => ['updated' => 4, 'kept' => 2, 'bogus' => 9]]],
		];

		$summary = (new FlowRunOutcomeSummary())->summarize(log: $log);

		self::assertSame(['created' => 3, 'updated' => 5, 'unchanged' => 3, 'kept' => 2, 'deleted' => 0, 'skipped' => 0, 'failed' => 0], $summary['outcomes']);
		self::assertSame(['write', 'leads'], array_keys($summary['steps']));
		self::assertSame(3, $summary['steps']['write']['outcomes']['created']);
		self::assertSame('openregister.object-write', $summary['steps']['leads']['type']);
	}//end testARunSumsTheStepOutcomesInTotalAndPerStep()

	public function testTheRunJsonCarriesItsModeAndSummaryButTheListingDoesNot(): void {
		$run = new FlowRun();
		$run->setContext([FlowRunMode::CONTEXT_KEY => FlowRunMode::DRY_RUN]);
		$run->setLog([['transition' => 'write', 'type' => 'w', 'report' => ['outcomes' => ['unchanged' => 7]]]]);

		$json = $run->jsonSerialize();

		self::assertSame('dry-run', $json['mode']);
		self::assertSame(7, $json['summary']['outcomes']['unchanged']);
		self::assertArrayNotHasKey('summary', $run->jsonSerializeSummary());
		self::assertSame('run', (new FlowRunMode())->of(context: null));
	}//end testTheRunJsonCarriesItsModeAndSummaryButTheListingDoesNot()

	public function testOneDryRunFlagIsReadFromEveryDryRunContext(): void {
		$mode = new FlowRunMode();

		self::assertTrue($mode->isDryRun(context: ['mode' => 'dry-run']));
		self::assertTrue($mode->isDryRun(context: ['dryRun' => true]));
		self::assertFalse($mode->isDryRun(context: ['runAs' => 'alice']));
		self::assertFalse($mode->isDryRun(context: null));
	}//end testOneDryRunFlagIsReadFromEveryDryRunContext()

	/**
	 * A step that passes its input on does not count the `_write` it inherited; its own records count.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#scenario-a-later-step-does-not-count-an-inherited-write-again
	 */
	public function testAnInheritedWriteIsNotCountedAgain(): void {
		$outcomes = new FlowWriteOutcomes();
		$created = FlowItems::item(json: ['_write' => $outcomes->record(outcome: 'created', uuid: 'a')]);
		$updated = FlowItems::item(json: ['_write' => $outcomes->record(outcome: 'updated', uuid: 'b')]);
		$own = FlowItems::item(json: ['_write' => $outcomes->record(outcome: 'unchanged', uuid: 'a')]);

		$counts = $outcomes->countOwnItems(items: [$created, $updated, $own], inherited: [$created, $updated]);

		self::assertSame(0, $counts['created']);
		self::assertSame(0, $counts['updated']);
		self::assertSame(1, $counts['unchanged']);
		self::assertSame(1, $outcomes->countOwnItems(items: [$created, $created], inherited: [$created])['created']);
	}//end testAnInheritedWriteIsNotCountedAgain()

	public function testARecordCarriesNoReasonUntilOneIsAdded(): void {
		$outcomes = new FlowWriteOutcomes();
		$record   = $outcomes->record(outcome: 'skipped', uuid: 'a');

		self::assertSame(['outcome' => 'skipped', 'uuid' => 'a', 'error' => null], $record);
		self::assertSame(
			['outcome' => 'skipped', 'uuid' => 'a', 'error' => 'not found'],
			$outcomes->withError(record: $record, error: 'not found')
		);
		self::assertSame($record, $outcomes->withError(record: $record, error: null));
	}//end testARecordCarriesNoReasonUntilOneIsAdded()
}//end class
