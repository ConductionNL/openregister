<?php

/**
 * A flow stop ends a run as stopped or failed, and says which gate closed when a gate raised it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowStop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The run status, run error and gate id a stop carries.
 *
 * @spec openspec/specs/flow-logic/spec.md
 */
#[CoversClass(FlowStop::class)]
final class FlowStopTest extends TestCase {

	public function testABareStopEndsTheRunAsStoppedWithoutAnError(): void {
		$stop = new FlowStop();

		$this->assertSame('stopped', $stop->getMessage());
		$this->assertFalse($stop->isError());
		$this->assertSame(FlowEngine::STATUS_STOPPED, $stop->runStatus());
		$this->assertNull($stop->runError());
		$this->assertNull($stop->checkId());
	}//end testABareStopEndsTheRunAsStoppedWithoutAnError()

	public function testADeliberateStopKeepsItsReasonOutOfTheRunError(): void {
		$stop = new FlowStop(reason: 'Nothing left to do');

		$this->assertSame('Nothing left to do', $stop->getMessage());
		$this->assertSame(FlowEngine::STATUS_STOPPED, $stop->runStatus());
		$this->assertNull($stop->runError(), 'a deliberate stop is not an error, whatever its reason says');
	}//end testADeliberateStopKeepsItsReasonOutOfTheRunError()

	public function testAnErrorStopFailsTheRunWithItsReasonAsTheError(): void {
		$stop = new FlowStop(reason: 'Payment provider refused', isError: true);

		$this->assertTrue($stop->isError());
		$this->assertSame(FlowEngine::STATUS_FAILED, $stop->runStatus());
		$this->assertSame('Payment provider refused', $stop->runError());
		$this->assertNull($stop->checkId());
	}//end testAnErrorStopFailsTheRunWithItsReasonAsTheError()

	public function testAStopRaisedByAGateNamesTheCheck(): void {
		$stop = new FlowStop(reason: 'Vetoed by oversight', checkId: 'four-eyes');

		$this->assertSame('four-eyes', $stop->checkId());
		$this->assertSame(FlowEngine::STATUS_STOPPED, $stop->runStatus());
		$this->assertSame('Vetoed by oversight', $stop->getMessage(), 'the check id is kept apart from the reason');
	}//end testAStopRaisedByAGateNamesTheCheck()

	public function testAStopIsARuntimeExceptionSoItUnwindsTheRun(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('halt');

		throw new FlowStop(reason: 'halt', isError: true, checkId: 'gate');
	}//end testAStopIsARuntimeExceptionSoItUnwindsTheRun()
}//end class
