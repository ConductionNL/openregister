<?php

/**
 * The allowed-origins reader is a contract the Compliance area owns, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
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

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Kernel\Contracts\Compliance\AllowedOriginsInterface;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class AllowedOriginsContractTest extends TestCase {

	/**
	 * The hardening policy implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testThePolicyKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Hardening\\AllowedOriginsInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(HardeningPolicy::class, AllowedOriginsInterface::class));
		$this->assertTrue(is_subclass_of(HardeningPolicy::class, $former));
	}//end testThePolicyKeepsTheFormerContractName()

	/**
	 * The contract lives in the Compliance contracts, keeps its one method and is bound to the policy.
	 *
	 * @return void
	 */
	public function testTheContractIsAComplianceContractBoundToThePolicy(): void {
		$contract = new ReflectionClass(AllowedOriginsInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Compliance', $contract->getNamespaceName());
		$this->assertSame(['allowedOrigins'], $methods);
		$this->assertStringContainsString(
			'AllowedOriginsInterface::class => HardeningPolicy::class',
			(string) file_get_contents((new ReflectionClass(ComplianceServiceBindings::class))->getFileName())
		);
	}//end testTheContractIsAComplianceContractBoundToThePolicy()
}//end class
