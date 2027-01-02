<?php

/**
 * Unit tests for ScheduleStep and ScheduleFlowWrites.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

use OCA\OpenRegister\AppHost\Scheduling\CompiledScheduleFlow;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleAuditTrail;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStore;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowWrites;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleStep;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Flow;
use PHPUnit\Framework\TestCase;

/**
 * The step carries its cron and node onto the flow; the writes bundle keeps each writer it was given.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
final class ScheduleValuesTest extends TestCase {
	public function testTheStepsCronAndNodeReachTheWrittenFlow(): void {
		$application = new ObjectEntity();
		$application->setUuid('app-uuid');
		$application->setObject(['slug' => 'dossiq']);
		$application->setOrganisation('org-1');

		$step     = new ScheduleStep(cron: '15 4 * * 1', node: ['type' => 'openregister.call-action', 'config' => ['action' => 'sync']]);
		$compiled = new CompiledScheduleFlow(
			release: new ScheduleRelease(application: $application, manifest: [], publisher: 'anna'),
			scheduleId: 'weekly',
			enabled: true,
			step: $step
		);

		$flow = new Flow();
		$compiled->applyTo($flow);

		$this->assertSame('15 4 * * 1', $flow->getCron());
		$this->assertStringContainsString('openregister.call-action', json_encode($flow->getNodes()));
	}

	public function testTheWritesKeepTheirStoreAndAudit(): void {
		$store  = $this->createMock(ScheduleFlowStore::class);
		$audit  = $this->createMock(ScheduleAuditTrail::class);
		$writes = new ScheduleFlowWrites(store: $store, audit: $audit);

		$this->assertSame($store, $writes->store);
		$this->assertSame($audit, $writes->audit);
	}
}
