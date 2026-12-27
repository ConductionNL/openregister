<?php

/**
 * Letting go of the rows of one part that a fragment no longer declares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetUndeclaredRows;
use OCA\OpenRegister\Service\ExampleSet\RecordLedger;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetUndeclaredRows
 * @uses   \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses   \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart
 * @uses   \OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations
 * @uses   \OCA\OpenRegister\Service\ExampleSet\FragmentPart
 * @uses   \OCA\OpenRegister\Service\ExampleSet\RecordLedger
 */
class ExampleSetUndeclaredRowsTest extends TestCase {
	public function testARowTheFragmentNoLongerDeclaresIsLetGoAndReported(): void {
		$record = ['views' => ['demo/kept' => ['id' => 1], 'demo/dropped' => ['id' => 2], 'other/view' => ['id' => 3], 'demo/kept#2' => ['id' => 4]]];
		$report = [];
		$fragment = ['app' => 'demo', 'views' => [['key' => 'kept']]];

		$changed = (new ExampleSetUndeclaredRows())->letGo(fragment: $fragment, part: 'views', noun: 'view', ledger: new RecordLedger(report: $report, record: $record));

		$this->assertTrue($changed);
		$this->assertSame(['demo/kept', 'other/view', 'demo/kept#2'], array_keys($record['views']));
		$this->assertSame(['view demo/dropped: the set no longer declares it'], $report['left']);
	}//end testARowTheFragmentNoLongerDeclaresIsLetGoAndReported()

	public function testNothingChangesWhenEveryHeldRowIsStillDeclared(): void {
		$record = ['tasks' => ['demo/a' => ['id' => 1]]];
		$report = [];
		$fragment = ['app' => 'demo', 'tasks' => [['key' => 'a']]];

		$changed = (new ExampleSetUndeclaredRows())->letGo(fragment: $fragment, part: 'tasks', noun: 'task', ledger: new RecordLedger(report: $report, record: $record));

		$this->assertFalse($changed);
		$this->assertSame(['tasks' => ['demo/a' => ['id' => 1]]], $record);
		$this->assertSame([], $report);
	}//end testNothingChangesWhenEveryHeldRowIsStillDeclared()
}//end class
