<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of CompiledScheduleFlow: applyTo writes a flow that then
 * matches, and any drift (graph, cron, enabled, owner, organisation, an
 * error status) makes it stop matching; ScheduleRelease names and uuids.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Scheduling\CompiledScheduleFlow;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleCadence;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleCall;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\AppHost\Scheduling\CompiledScheduleFlow
 * @covers \OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease
 * @uses \OCA\OpenRegister\AppHost\Scheduling\ScheduleCadence
 * @uses \OCA\OpenRegister\AppHost\Scheduling\ScheduleCall
 * @uses \OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor
 * @uses \OCA\OpenRegister\Db\Flow
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 */
final class CompiledScheduleFlowMatchTest extends TestCase {

	private function compiled(bool $enabled = true, string $organisation = 'org-1'): CompiledScheduleFlow {
		$application = new ObjectEntity();
		$application->setUuid('app-uuid');
		$application->setObject(['slug' => 'dossiq']);
		$application->setOrganisation($organisation);

		return new CompiledScheduleFlow(
			release: new ScheduleRelease(application: $application, manifest: [], publisher: 'anna'),
			schedule: new ScheduleDescriptor('nightly', new ScheduleCadence(null, '0 2 * * *'), new ScheduleCall('sync'), $enabled),
			cron: '0 2 * * *',
			node: ['type' => 'openregister.call-action', 'config' => ['action' => 'sync']]
		);
	}//end compiled()

	private function applied(?CompiledScheduleFlow $compiled = null): Flow {
		$flow = new Flow();
		($compiled ?? $this->compiled())->applyTo($flow);
		return $flow;
	}//end applied()

	public function testApplyToWritesAMatchingFlow(): void {
		$compiled = $this->compiled();
		$flow     = $this->applied($compiled);

		$this->assertSame('dossiq: nightly', $flow->getName());
		$this->assertSame('0 2 * * *', $flow->getCron());
		$this->assertSame('app-uuid', $flow->getApplicationSlug());
		$this->assertSame('anna', $flow->getOwner());
		$this->assertSame('org-1', $flow->getOrganisation());
		$this->assertSame(
			['cron' => '0 2 * * *', 'runAs' => 'anna'],
			$flow->getNodes()[0]['config']
		);
		$this->assertSame(['id' => 'e2', 'from' => 'run', 'to' => 'end'], $flow->getEdges()[1]);
		$this->assertTrue($compiled->graphMatches($flow));
		$this->assertTrue($compiled->matches($flow));
	}//end testApplyToWritesAMatchingFlow()

	public function testGraphDriftStopsTheMatch(): void {
		$compiled = $this->compiled();

		$cron = $this->applied();
		$cron->setCron('0 3 * * *');
		$this->assertFalse($compiled->graphMatches($cron));

		$nodes = $this->applied();
		$changed = $nodes->getNodes();
		$changed[1]['config'] = ['action' => 'other'];
		$nodes->setNodes($changed);
		$this->assertFalse($compiled->graphMatches($nodes));
		$this->assertFalse($compiled->matches($nodes));

		$edges = $this->applied();
		$edges->setEdges([]);
		$this->assertFalse($compiled->graphMatches($edges));
	}//end testGraphDriftStopsTheMatch()

	public function testStateDriftStopsTheMatch(): void {
		$compiled = $this->compiled();

		$disabled = $this->applied();
		$disabled->setEnabled(false);
		$this->assertTrue($compiled->graphMatches($disabled));
		$this->assertFalse($compiled->matches($disabled));

		$owner = $this->applied();
		$owner->setOwner('bram');
		$this->assertFalse($compiled->matches($owner));

		$organisation = $this->applied();
		$organisation->setOrganisation('org-2');
		$this->assertFalse($compiled->matches($organisation));

		$failed = $this->applied();
		$failed->setStatus(Flow::STATUS_ERROR);
		$this->assertFalse($compiled->matches($failed));
	}//end testStateDriftStopsTheMatch()

	public function testReleaseNamesAndAStableFlowUuid(): void {
		$compiled = $this->compiled(true, '  ');

		$this->assertNull($compiled->release->organisation());
		$this->assertSame($compiled->uuid(), $this->compiled()->uuid());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-3[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $compiled->uuid());

		$bare = new ObjectEntity();
		$bare->setUuid('u-9');
		$this->assertSame('u-9', (new ScheduleRelease(application: $bare, manifest: [], publisher: null))->slug());
	}//end testReleaseNamesAndAStableFlowUuid()
}//end class
