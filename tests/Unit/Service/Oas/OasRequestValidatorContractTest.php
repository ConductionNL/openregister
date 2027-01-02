<?php

/**
 * The OAS request validator is a Kernel contract, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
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

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Kernel\Contracts\OasRequestValidatorInterface;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\CoreServiceBindings;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class OasRequestValidatorContractTest extends TestCase {

	/**
	 * The validator implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheValidatorKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Oas\\OasRequestValidatorInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(OasRequestValidator::class, OasRequestValidatorInterface::class));
		$this->assertTrue(is_subclass_of(OasRequestValidator::class, $former));
	}//end testTheValidatorKeepsTheFormerContractName()

	/**
	 * The contract lives in the Kernel contracts, is bound to the validator and keeps its one method.
	 *
	 * @return void
	 */
	public function testTheContractIsAKernelContractBoundToTheValidator(): void {
		$contract = new ReflectionClass(OasRequestValidatorInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts', $contract->getNamespaceName());
		$this->assertSame(['validate'], $methods);
		$this->assertSame(OasRequestValidator::class, CoreServiceBindings::BINDINGS[OasRequestValidatorInterface::class] ?? null);
	}//end testTheContractIsAKernelContractBoundToTheValidator()
}//end class
