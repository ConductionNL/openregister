<?php

/**
 * Unit tests for LifecycleStepTiming and how LifecycleScheduleStep exposes it.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleStep;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStepTiming;
use PHPUnit\Framework\TestCase;

/**
 * A step's moment, open timer and cancel reason come from its timing, unchanged.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleStepTimingTest extends TestCase {

	public function testTheReasonDefaultsToNone(): void {
		$moment = new DateTimeImmutable('2027-01-05T09:00:00Z');
		$timing = new LifecycleStepTiming(moment: $moment, timer: null);

		self::assertSame($moment, $timing->moment);
		self::assertNull($timing->timer);
		self::assertNull($timing->reason);
	}//end testTheReasonDefaultsToNone()

	public function testTheStepExposesItsTimingAsItsOwnProperties(): void {
		$object = new ObjectEntity();
		$object->setUuid('round-1');
		$timer = new FlowTimer();
		$timer->setUuid('timer-1');
		$now = new DateTimeImmutable('2027-01-01T10:00:00Z');

		$step = new LifecycleScheduleStep(
			object: $object,
			name: 'close-booking',
			timing: new LifecycleStepTiming(moment: null, timer: $timer, reason: 'The object was deleted.'),
			now: $now,
		);

		self::assertSame($object, $step->object);
		self::assertSame('close-booking', $step->name);
		self::assertSame($now, $step->now);
		self::assertNull($step->moment);
		self::assertSame($timer, $step->timer);
		self::assertSame('The object was deleted.', $step->reason);
	}//end testTheStepExposesItsTimingAsItsOwnProperties()
}//end class
