<?php

/**
 * The register descriptor service is a contract the Configuration area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Configuration\RegisterDescriptorServiceInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\RegisterDescriptorService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class RegisterDescriptorServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\RegisterDescriptorServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(RegisterDescriptorService::class, RegisterDescriptorServiceInterface::class));
		$this->assertTrue(is_subclass_of(RegisterDescriptorService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Configuration contracts, is bound to the service and keeps its methods and states.
	 *
	 * @return void
	 */
	public function testTheContractIsAConfigurationContractBoundToTheService(): void {
		$contract = new ReflectionClass(RegisterDescriptorServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Configuration', $contract->getNamespaceName());
		$this->assertSame(['inventory', 'reimportMock', 'reimportShipped'], $methods);
		$this->assertSame('behind', RegisterDescriptorServiceInterface::STATE_BEHIND);
		$this->assertSame(RegisterDescriptorService::class, ContractBindings::bindings()[RegisterDescriptorServiceInterface::class] ?? null);
	}//end testTheContractIsAConfigurationContractBoundToTheService()
}//end class
