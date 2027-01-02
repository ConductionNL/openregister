<?php

/**
 * The audit retention resolver is a contract the Compliance area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditRetentionResolverInterface;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class AuditRetentionResolverContractTest extends TestCase {

	/**
	 * The resolver implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheResolverKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\AuditRetentionResolverInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(AuditRetentionResolver::class, AuditRetentionResolverInterface::class));
		$this->assertTrue(is_subclass_of(AuditRetentionResolver::class, $former));
	}//end testTheResolverKeepsTheFormerContractName()

	/**
	 * The contract lives in the Compliance contracts, is bound to the resolver and keeps its one method.
	 *
	 * @return void
	 */
	public function testTheContractIsAComplianceContractBoundToTheResolver(): void {
		$contract = new ReflectionClass(AuditRetentionResolverInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Compliance', $contract->getNamespaceName());
		$this->assertSame(['resolve'], $methods);
		$this->assertSame(AuditRetentionResolver::class, ComplianceServiceBindings::BINDINGS[AuditRetentionResolverInterface::class] ?? null);
	}//end testTheContractIsAComplianceContractBoundToTheResolver()
}//end class
