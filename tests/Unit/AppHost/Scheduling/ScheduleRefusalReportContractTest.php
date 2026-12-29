<?php

/**
 * The schedule refusal report is a contract Processes offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Scheduling
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusals;
use OCA\OpenRegister\Kernel\Contracts\Processes\ScheduleRefusalReportInterface;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @covers \OCA\OpenRegister\Kernel\Contracts\Processes\ScheduleRefusalReportInterface
 */
class ScheduleRefusalReportContractTest extends TestCase {

	/**
	 * The refusal store implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheStoreKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\AppHost\\Scheduling\\ScheduleRefusalReportInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(ScheduleRefusals::class, ScheduleRefusalReportInterface::class));
		$this->assertTrue(is_subclass_of(ScheduleRefusals::class, $former));
	}//end testTheStoreKeepsTheFormerContractName()

	/**
	 * The contract lives in the Processes contracts and still binds to the refusal store.
	 *
	 * @return void
	 */
	public function testTheContractIsAProcessesContractBoundToTheStore(): void {
		$namespace = (new ReflectionClass(ScheduleRefusalReportInterface::class))->getNamespaceName();
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Processes', $namespace);

		$source = (string) file_get_contents((string) (new ReflectionClass(FlowWiring::class))->getFileName());
		$this->assertStringContainsString('ScheduleRefusalReportInterface::class => ScheduleRefusals::class', $source);
	}//end testTheContractIsAProcessesContractBoundToTheStore()
}//end class
