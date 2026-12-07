<?php

/**
 * The service carriers two background jobs take: each hands back exactly the services it was built with.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\RecomputeTimersForCalendarJobServices;
use OCA\OpenRegister\BackgroundJob\Support\SchemaRunServices;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\SchemaRunStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowTimerControlInterface;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use OCA\OpenRegister\Service\Schema\SchemaBatchMigratorInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use PHPUnit\Framework\TestCase;

/**
 * Built for real (the job tests mock them, so their constructors never ran).
 */
class JobServiceCarriersDirectTest extends TestCase {

	/**
	 * SchemaRunServices carries the run store, the revalidator and the migrator.
	 *
	 * @return void
	 */
	public function testSchemaRunServicesCarriesWhatItWasGiven(): void {
		$runs     = $this->createMock(SchemaRunStoreInterface::class);
		$validate = $this->createMock(SchemaRevalidatorInterface::class);
		$migrate  = $this->createMock(SchemaBatchMigratorInterface::class);

		$services = new SchemaRunServices(runMapper: $runs, revalidationService: $validate, migrationService: $migrate);

		$this->assertSame($runs, $services->runMapper);
		$this->assertSame($validate, $services->revalidationService);
		$this->assertSame($migrate, $services->migrationService);
	}//end testSchemaRunServicesCarriesWhatItWasGiven()

	/**
	 * RecomputeTimersForCalendarJobServices carries the timer store, the supersession path and the rule.
	 *
	 * @return void
	 */
	public function testRecomputeTimersServicesCarriesWhatItWasGiven(): void {
		$timers    = $this->createMock(FlowTimerMapperInterface::class);
		$control   = $this->createMock(FlowTimerControlInterface::class);
		$recompute = $this->createMock(CalendarRecomputeInterface::class);

		$services = new RecomputeTimersForCalendarJobServices(timers: $timers, service: $control, recompute: $recompute);

		$this->assertSame($timers, $services->timers);
		$this->assertSame($control, $services->service);
		$this->assertSame($recompute, $services->recompute);
	}//end testRecomputeTimersServicesCarriesWhatItWasGiven()
}//end class
