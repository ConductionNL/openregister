<?php

/**
 * The audit row written when a scheduled flow's run-as account changes:
 * on the application object, by the publisher, from the previous account to
 * the publisher, with the object's retention.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Scheduling
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Scheduling\CompiledScheduleFlow;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleAuditTrail;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

/**
 * ScheduleAuditTrail::recordRunAs.
 *
 * @covers \OCA\OpenRegister\AppHost\Scheduling\ScheduleAuditTrail
 * @uses   \OCA\OpenRegister\AppHost\Scheduling\CompiledScheduleFlow
 * @uses   \OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor
 * @uses   \OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease
 * @uses   \OCA\OpenRegister\Db\AuditTrail
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\AppHost\Scheduling\ScheduleCadence
 * @uses \OCA\OpenRegister\AppHost\Scheduling\ScheduleCall
 */
class ScheduleAuditTrailTest extends TestCase {

	public function testTheRunAsChangeIsAuditedOnTheApplicationByThePublisher(): void {
		$application = new ObjectEntity();
		$application->setId(31);
		$application->setUuid('app-uuid');
		$application->setRegister('4');
		$application->setSchema('9');
		$release  = new ScheduleRelease($application, [], 'anna');
		$schedule = ScheduleDescriptor::fromArray(['id' => 'nightly', 'action' => 'crm.cleanup', 'cron' => '0 2 * * *'], 0);
		$compiled = new CompiledScheduleFlow($release, $schedule, '0 2 * * *', []);

		$written = [];
		$audit   = $this->createMock(AuditTrailMapper::class);
		$audit->expects($this->once())->method('applyRetentionExpiry')
			->with($this->isInstanceOf(AuditTrail::class), $this->identicalTo($application));
		$audit->expects($this->once())->method('insert')->willReturnCallback(static function (AuditTrail $entry) use (&$written): AuditTrail {
			$written[] = $entry;
			return $entry;
		});

		(new ScheduleAuditTrail($audit))->recordRunAs($compiled, 'bert');

		$this->assertCount(1, $written);
		$entry = $written[0];
		$this->assertSame(ScheduleAuditTrail::ACTION, $entry->getAction());
		$this->assertSame('anna', $entry->getUser());
		$this->assertSame(31, $entry->getObject());
		$this->assertSame('app-uuid', $entry->getObjectUuid());
		$this->assertSame(4, $entry->getRegister());
		$this->assertSame(9, $entry->getSchema());
		$this->assertSame(['schedule' => 'nightly', 'from' => 'bert', 'to' => 'anna'], $entry->getChanged());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', (string)$entry->getUuid());
		$this->assertNotNull($entry->getCreated());
	}//end testTheRunAsChangeIsAuditedOnTheApplicationByThePublisher()
}//end class
