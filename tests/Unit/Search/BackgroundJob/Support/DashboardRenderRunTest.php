<?php

/**
 * Unit tests for DashboardRenderRun.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\BackgroundJob\Support;
use DateTimeImmutable;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\BackgroundJob\Support\DashboardRenderRun;
use PHPUnit\Framework\TestCase;

/**
 * One scheduled dashboard render: its schedule and delivery read from the payload.
 */
class DashboardRenderRunTest extends TestCase {

	/**
	 * A run over the given payload.
	 *
	 * @param array<string, mixed> $payload The dashboard's payload.
	 *
	 * @return DashboardRenderRun
	 */
	private function renderRun(array $payload): DashboardRenderRun {
		return new DashboardRenderRun(dashboard: new ObjectEntity(), payload: $payload);
	}//end renderRun()

	/**
	 * Schedule and delivery are read as stored.
	 *
	 * @return void
	 */
	public function testScheduleAndDeliveryAreReadAsStored(): void {
		$run = $this->renderRun(payload: ['schedule' => '0 7 * * 1', 'delivery' => ['email' => ['j.devries@example.nl']]]);

		$this->assertSame(expected: '0 7 * * 1', actual: $run->schedule());
		$this->assertSame(expected: ['email' => ['j.devries@example.nl']], actual: $run->delivery());
	}//end testScheduleAndDeliveryAreReadAsStored()

	/**
	 * A dashboard without them has no schedule and an empty delivery.
	 *
	 * @return void
	 */
	public function testMissingScheduleAndDeliveryAreNullAndEmpty(): void {
		$run = $this->renderRun(payload: []);

		$this->assertNull(actual: $run->schedule());
		$this->assertSame(expected: [], actual: $run->delivery());
	}//end testMissingScheduleAndDeliveryAreNullAndEmpty()

	/**
	 * A delivery that is not a list of channels is read as none, so a bad payload never breaks the pass.
	 *
	 * @return void
	 */
	public function testANonArrayDeliveryIsReadAsNone(): void {
		$this->assertSame(expected: [], actual: $this->renderRun(payload: ['delivery' => 'email'])->delivery());
	}//end testANonArrayDeliveryIsReadAsNone()
}//end class
