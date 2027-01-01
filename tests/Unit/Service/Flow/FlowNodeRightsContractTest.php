<?php

/**
 * The flow-node rights guard is a contract Processes offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(FlowNodeRightsGuard::class)]
class FlowNodeRightsContractTest extends TestCase {

	/**
	 * The guard implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheGuardKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Flow\\FlowNodeRightsGuardInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(FlowNodeRightsGuard::class, FlowNodeRightsGuardInterface::class));
		$this->assertTrue(is_subclass_of(FlowNodeRightsGuard::class, $former));
	}//end testTheGuardKeepsTheFormerContractName()

	/**
	 * The contract lives in the Processes contracts and still binds to the guard.
	 *
	 * @return void
	 */
	public function testTheContractIsAProcessesContractBoundToTheGuard(): void {
		$this->assertSame(
			'OCA\\OpenRegister\\Kernel\\Contracts\\Processes',
			(new ReflectionClass(FlowNodeRightsGuardInterface::class))->getNamespaceName()
		);
		$this->assertSame(FlowNodeRightsGuard::class, ProcessesServiceBindings::BINDINGS[FlowNodeRightsGuardInterface::class]);
	}//end testTheContractIsAProcessesContractBoundToTheGuard()
}//end class
