<?php

/**
 * Unit tests for FlowRunTerminalEvent: it carries the run and its status, and
 * a failed-write count is added on a copy, never below zero.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Event\FlowRunTerminalEvent::class)]
class FlowRunTerminalEventTest extends TestCase {

	/**
	 * The event carries the run and its terminal status, with no failed writes yet.
	 *
	 * @return void
	 */
	public function testItCarriesTheRunAndItsStatus(): void {
		$event = new FlowRunTerminalEvent(runUuid: 'run-1', status: 'failed');

		$this->assertSame('run-1', $event->getRunUuid());
		$this->assertSame('failed', $event->getStatus());
		$this->assertSame(0, $event->getFailedWrites());
	}//end testItCarriesTheRunAndItsStatus()

	/**
	 * A failed-write count lands on a copy; the original event keeps zero.
	 *
	 * @return void
	 */
	public function testFailedWritesAreSetOnACopy(): void {
		$event = new FlowRunTerminalEvent(runUuid: 'run-2', status: 'completed');
		$copy  = $event->withFailedWrites(count: 3);

		$this->assertNotSame($event, $copy);
		$this->assertSame(3, $copy->getFailedWrites());
		$this->assertSame('run-2', $copy->getRunUuid());
		$this->assertSame('completed', $copy->getStatus());
		$this->assertSame(0, $event->getFailedWrites());
	}//end testFailedWritesAreSetOnACopy()

	/**
	 * A negative count is read as no failed writes.
	 *
	 * @return void
	 */
	public function testANegativeCountIsReadAsZero(): void {
		$copy = (new FlowRunTerminalEvent(runUuid: 'run-3', status: 'cancelled'))->withFailedWrites(count: -4);

		$this->assertSame(0, $copy->getFailedWrites());
	}//end testANegativeCountIsReadAsZero()
}//end class
