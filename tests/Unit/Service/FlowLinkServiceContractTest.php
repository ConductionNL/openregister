<?php

/**
 * The Flow link service is a contract the Integrations area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Integrations\FlowLinkServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedFlowOperationsInterface;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class FlowLinkServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\FlowLinkServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(FlowLinkService::class, FlowLinkServiceInterface::class));
		$this->assertTrue(is_subclass_of(FlowLinkService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Integrations contracts, is bound to the service, keeps its six methods
	 * and still serves the linked-flow reads.
	 *
	 * @return void
	 */
	public function testTheContractIsAnIntegrationsContractBoundToTheService(): void {
		$contract = new ReflectionClass(FlowLinkServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Integrations', $contract->getNamespaceName());
		$expected = ['getAvailableOperations', 'getLinkedOperations', 'isCurrentUserAdmin', 'isFlowAvailable', 'linkOperation', 'unlinkOperation'];
		$this->assertSame($expected, $methods);
		$this->assertSame(FlowLinkService::class, IntegrationWiring::bindings()[FlowLinkServiceInterface::class] ?? null);
		$this->assertSame(FlowLinkServiceInterface::class, IntegrationWiring::bindings()[LinkedFlowOperationsInterface::class] ?? null);
	}//end testTheContractIsAnIntegrationsContractBoundToTheService()
}//end class
