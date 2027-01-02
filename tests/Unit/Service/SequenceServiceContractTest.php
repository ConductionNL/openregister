<?php

/**
 * The sequence service is a contract the Processes area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Processes\SequenceServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\SequenceService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class SequenceServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\SequenceServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SequenceService::class, SequenceServiceInterface::class));
		$this->assertTrue(is_subclass_of(SequenceService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Processes contracts, is bound to the service and keeps its two methods.
	 *
	 * @return void
	 */
	public function testTheContractIsAProcessesContractBoundToTheService(): void {
		$contract = new ReflectionClass(SequenceServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Processes', $contract->getNamespaceName());
		$this->assertSame(['advanceTo', 'reserveNext'], $methods);
		$this->assertSame(SequenceService::class, FlowWiring::bindings()[SequenceServiceInterface::class] ?? null);
	}//end testTheContractIsAProcessesContractBoundToTheService()
}//end class
