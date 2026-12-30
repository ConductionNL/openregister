<?php

/**
 * Unit tests for ObjectFlowRunList.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use OCA\OpenRegister\Service\Flow\ObjectFlowRunList;
use PHPUnit\Framework\TestCase;

class ObjectFlowRunListTest extends TestCase {

	public function testRunsAreListedNewestFirstWithFlowNameAndStatus(): void {
		$rows = [
			['flowRun' => 'run-a', 'flowNode' => 'map', 'flowStep' => 2, 'created' => '2026-12-01T10:00:00+00:00'],
			['flowRun' => 'run-b', 'flowNode' => 'save', 'flowStep' => 1, 'created' => '2026-12-02T10:00:00+00:00'],
			['flowRun' => 'run-a', 'flowNode' => 'save', 'flowStep' => 1, 'created' => '2026-12-01T11:00:00+00:00'],
		];
		$kept = [
			'run-a' => ['flowName' => 'Sync contracts', 'status' => 'completed'],
			'run-b' => ['flowName' => 'Publish', 'status' => 'failed'],
		];

		$list = (new ObjectFlowRunList())->listRuns(rows: $rows, kept: $kept);

		self::assertSame(['run-b', 'run-a'], array_column($list, 'run'));
		self::assertSame('Publish', $list[0]['flowName']);
		self::assertSame('failed', $list[0]['status']);
		self::assertSame(['map', 'save'], $list[1]['nodes']);
		self::assertSame(1, $list[1]['step']);
		self::assertSame(2, $list[1]['changes']);
		self::assertSame('2026-12-01T11:00:00+00:00', $list[1]['lastAt']);
	}//end testRunsAreListedNewestFirstWithFlowNameAndStatus()

	public function testAPrunedRunIsListedFromItsRowsAndMarkedNotKept(): void {
		$rows = [['flowRun' => 'gone', 'flowNode' => 'map', 'flowStep' => 3, 'created' => '2026-12-01T10:00:00+00:00']];

		$list = (new ObjectFlowRunList())->listRuns(rows: $rows, kept: []);

		self::assertCount(1, $list);
		self::assertFalse($list[0]['kept']);
		self::assertSame('', $list[0]['flowName']);
		self::assertSame(['map'], $list[0]['nodes']);
	}//end testAPrunedRunIsListedFromItsRowsAndMarkedNotKept()

	public function testAKeptRunIsMarkedKept(): void {
		$rows = [['flowRun' => 'live', 'created' => '2026-12-01T10:00:00+00:00']];
		$kept = ['live' => ['flowName' => 'Flow', 'status' => 'running']];

		$list = (new ObjectFlowRunList())->listRuns(rows: $rows, kept: $kept);

		self::assertTrue($list[0]['kept']);
		self::assertNull($list[0]['step']);
	}//end testAKeptRunIsMarkedKept()

	public function testRowsWithoutARunAndAnObjectNoFlowTouchedGiveAnEmptyList(): void {
		$list = new ObjectFlowRunList();

		self::assertSame([], $list->listRuns(rows: [], kept: []));
		self::assertSame([], $list->listRuns(rows: [['flowRun' => '  '], ['created' => 'x'], ['flowRun' => 5]], kept: []));
	}//end testRowsWithoutARunAndAnObjectNoFlowTouchedGiveAnEmptyList()
}//end class
