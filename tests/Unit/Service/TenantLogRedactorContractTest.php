<?php

/**
 * The tenant log redactor is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\TenantLogRedactorInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\TenancyCollaborators;
use OCA\OpenRegister\Service\TenantLogRedactor;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Checks the contract's place, its methods, its binding and its former name.
 */
#[CoversNothing]
class TenantLogRedactorContractTest extends TestCase {

	/**
	 * The redactor implements the contract under its new and its former name.
	 *
	 * The former name resolves through the class-alias map that tests/bootstrap-unit.php loads;
	 * under a bootstrap without it (phpunit-unit-local.xml) this check fails.
	 *
	 * @return void
	 */
	public function testTheRedactorKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\TenantLogRedactorInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(TenantLogRedactor::class, TenantLogRedactorInterface::class));
		$this->assertTrue(is_subclass_of(TenantLogRedactor::class, $former));
	}//end testTheRedactorKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, offers line() and pseudonym(), and Core binds it to the redactor.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheRedactor(): void {
		$contract = new ReflectionClass(TenantLogRedactorInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['line', 'pseudonym'], $methods);
		$this->assertSame(TenantLogRedactor::class, CoreServiceBindings::BINDINGS[TenantLogRedactorInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheRedactor()

	/**
	 * The tenancy collaborators hand out a redactor typed by the contract, with or without app config.
	 *
	 * @return void
	 */
	public function testTheTenancyCollaboratorsHandOutTheContract(): void {
		$this->assertInstanceOf(TenantLogRedactorInterface::class, TenancyCollaborators::tenantLogRedactor(null));
	}//end testTheTenancyCollaboratorsHandOutTheContract()
}//end class
