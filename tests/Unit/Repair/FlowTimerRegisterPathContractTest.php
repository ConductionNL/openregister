<?php

/**
 * The flow-timer register path is a contract the Processes area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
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

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Kernel\Contracts\Processes\FlowTimerRegisterPathInterface;
use OCA\OpenRegister\Repair\SeedFlowTimerRegister;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowTimerRegisterPathContractTest extends TestCase {

	/**
	 * The seed step implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheSeedStepKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Repair\\FlowTimerRegisterPathInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SeedFlowTimerRegister::class, FlowTimerRegisterPathInterface::class));
		$this->assertTrue(is_subclass_of(SeedFlowTimerRegister::class, $former));
		$this->assertSame('/lib/Settings/flow_timer_register.json', constant($former.'::REGISTER_PATH'));
	}//end testTheSeedStepKeepsTheFormerContractName()

	/**
	 * The contract lives in the Processes contracts and names a descriptor that ships.
	 *
	 * @return void
	 */
	public function testTheContractIsAProcessesContractNamingAShippedFile(): void {
		$contract = new ReflectionClass(FlowTimerRegisterPathInterface::class);
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Processes', $contract->getNamespaceName());
		$this->assertFileExists(dirname(__DIR__, 3).FlowTimerRegisterPathInterface::REGISTER_PATH);
	}//end testTheContractIsAProcessesContractNamingAShippedFile()
}//end class
