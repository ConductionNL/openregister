<?php

/**
 * The audit log service is a contract the Compliance area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Compliance\LogServiceInterface;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\LogService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class LogServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\LogServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(LogService::class, LogServiceInterface::class));
		$this->assertTrue(is_subclass_of(LogService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Compliance contracts, is bound to the service and keeps its eight methods.
	 *
	 * @return void
	 */
	public function testTheContractIsAComplianceContractBoundToTheService(): void {
		$contract = new ReflectionClass(LogServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Compliance', $contract->getNamespaceName());
		$this->assertSame(
			['count', 'countAllLogs', 'exportLogs', 'exportRows', 'getAllLogs', 'getLog', 'getLogs', 'maskExplicitReveal'],
			$methods
		);
		$this->assertSame(LogService::class, ComplianceServiceBindings::BINDINGS[LogServiceInterface::class] ?? null);
	}//end testTheContractIsAComplianceContractBoundToTheService()
}//end class
