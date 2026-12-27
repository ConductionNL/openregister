<?php

/**
 * Direct tests for FlowRunMigrationMapping: how places, steps, streams and timers map onto the target definition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Service\Flow\FlowRunMigration;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationMapping;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowRunMigrationMapping
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunMigration
 * @uses \OCA\OpenRegister\Service\Flow\FlowGraph
 */
final class FlowRunMigrationMappingTest extends TestCase {

	/**
	 * A place keeps its edge suffix when its node is renamed; an unmapped place stays where it is.
	 *
	 * @return void
	 */
	public function testRekeyedRenamesTheNodeAndKeepsTheSuffix(): void {
		$moved = (new FlowRunMigrationMapping())->rekeyed(byPlace: ['old#e1' => 'x', 'old' => 'y', 'same' => 'z'], mapping: ['old' => 'new']);

		$this->assertSame(['new#e1' => 'x', 'new' => 'y', 'same' => 'z'], $moved);
	}//end testRekeyedRenamesTheNodeAndKeepsTheSuffix()

	/**
	 * A place splits into its node id and its '#' suffix, or into the node id and nothing.
	 *
	 * @return void
	 */
	public function testSplitPlaceWithAndWithoutASuffix(): void {
		$mapping = new FlowRunMigrationMapping();

		$this->assertSame(['node', '#edge'], $mapping->splitPlace(place: 'node#edge'));
		$this->assertSame(['node', ''], $mapping->splitPlace(place: 'node'));
	}//end testSplitPlaceWithAndWithoutASuffix()

	/**
	 * A step maps to its new node id; an empty id, an unmapped node or a node mapped to itself gives ''.
	 *
	 * @return void
	 */
	public function testMappedStepFallsBackToEmpty(): void {
		$mapping = new FlowRunMigrationMapping();
		$map     = ['old' => 'new#e', 'keep' => 'keep'];

		$this->assertSame('new', $mapping->mappedStep(nodeId: 'old', mapping: $map));
		$this->assertSame('', $mapping->mappedStep(nodeId: 'keep', mapping: $map));
		$this->assertSame('', $mapping->mappedStep(nodeId: 'other', mapping: $map));
		$this->assertSame('', $mapping->mappedStep(nodeId: '', mapping: $map));
	}//end testMappedStepFallsBackToEmpty()

	/**
	 * A timer moved when its (trimmed) node id is a key of the mapping.
	 *
	 * @return void
	 */
	public function testNodeMovedReadsTheTimersNode(): void {
		$mapping = new FlowRunMigrationMapping();
		$timer   = new FlowTimer();
		$timer->setNodeId(' old ');

		$this->assertTrue($mapping->nodeMoved(timer: $timer, mapping: ['old' => 'new']));
		$this->assertFalse($mapping->nodeMoved(timer: $timer, mapping: ['other' => 'new']));
		$this->assertFalse($mapping->nodeMoved(timer: new FlowTimer(), mapping: ['' => 'new']));
	}//end testNodeMovedReadsTheTimersNode()

	/**
	 * A live stream gets its new place; an unmapped, empty-place or finished stream gets null.
	 *
	 * @return void
	 */
	public function testStreamTargetIsNullWhenNothingMoves(): void {
		$mapping = new FlowRunMigrationMapping();
		$live    = new FlowStream();
		$live->setPlace('old#e1');
		$live->setStatus('active');
		$unmapped = new FlowStream();
		$unmapped->setPlace('same');
		$unmapped->setStatus('active');
		$done = new FlowStream();
		$done->setPlace('old');
		$done->setStatus(FlowRun::TERMINAL[0]);

		$this->assertSame('new#e1', $mapping->streamTarget(stream: $live, mapping: ['old' => 'new']));
		$this->assertNull($mapping->streamTarget(stream: $unmapped, mapping: ['old' => 'new']));
		$this->assertNull($mapping->streamTarget(stream: $done, mapping: ['old' => 'new']));
		$this->assertNull($mapping->streamTarget(stream: new FlowStream(), mapping: ['old' => 'new']));
	}//end testStreamTargetIsNullWhenNothingMoves()

	/**
	 * Only a run of the asked version in a migratable status is migratable; anything else is not.
	 *
	 * @return void
	 */
	public function testMigratableOnChecksVersionAndStatus(): void {
		$mapping = new FlowRunMigrationMapping();
		$run     = new FlowRun();
		$run->setFlowVersion(2);
		$run->setStatus('running');
		$finished = new FlowRun();
		$finished->setFlowVersion(2);
		$finished->setStatus('completed');

		$this->assertTrue($mapping->migratableOn(run: $run, version: 2));
		$this->assertFalse($mapping->migratableOn(run: $run, version: 3));
		$this->assertFalse($mapping->migratableOn(run: $finished, version: 2));
		$this->assertFalse($mapping->migratableOn(run: ['status' => 'running'], version: 2));
	}//end testMigratableOnChecksVersionAndStatus()

	/**
	 * The log entry names the versions, the mapping, the reason and the actor.
	 *
	 * @return void
	 */
	public function testLogEntryCarriesTheMigration(): void {
		$run = new FlowRun();
		$run->setFlowVersion(1);
		$request   = new FlowRunMigration(runUuid: 'r-1', targetVersion: 2, reason: 'renamed', actor: 'anna');
		$migration = $request->withPlan(mapping: ['a' => 'b'], dryRun: false);

		$entry = (new FlowRunMigrationMapping())->logEntry(run: $run, migration: $migration);

		$this->assertSame(FlowRunMigrationService::LOG_ENTRY, $entry['type']);
		$this->assertSame(1, $entry['fromVersion']);
		$this->assertSame(2, $entry['toVersion']);
		$this->assertSame(['a' => 'b'], $entry['mapping']);
		$this->assertSame('renamed', $entry['reason']);
		$this->assertSame('anna', $entry['actor']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string)$entry['at']);
	}//end testLogEntryCarriesTheMigration()
}//end class
