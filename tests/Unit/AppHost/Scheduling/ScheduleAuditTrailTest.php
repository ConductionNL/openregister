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
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ObjectAuditLineInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ScheduleAuditTrail::recordRunAs.
 */
#[CoversClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleAuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Scheduling\CompiledScheduleFlow::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ScheduleAuditTrailTest extends TestCase {

	public function testTheRunAsChangeIsAuditedOnTheApplicationByThePublisher(): void {
		$application = new ObjectEntity();
		$application->setId(31);
		$application->setUuid('app-uuid');
		$application->setRegister('4');
		$application->setSchema('9');
		$release = new ScheduleRelease($application, [], 'anna');
		$compiled = new CompiledScheduleFlow($release, 'nightly', true, new \OCA\OpenRegister\AppHost\Scheduling\ScheduleStep('0 2 * * *', []));

		$audit = $this->createMock(ObjectAuditLineInterface::class);
		$audit->expects($this->once())->method('recordObjectLine')->with(
			$this->identicalTo($application),
			ScheduleAuditTrail::ACTION,
			'anna',
			['schedule' => 'nightly', 'from' => 'bert', 'to' => 'anna']
		);

		(new ScheduleAuditTrail($audit))->recordRunAs($compiled, 'bert');
	}//end testTheRunAsChangeIsAuditedOnTheApplicationByThePublisher()
}//end class
