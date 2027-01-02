<?php

/**
 * The decision-table validator is a Kernel contract, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn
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

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn;

use OCA\OpenRegister\Kernel\Contracts\DecisionTableValidatorInterface;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class DecisionTableValidatorContractTest extends TestCase {

	/**
	 * The validator implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheValidatorKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Dmn\\DecisionTableValidatorInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(DecisionTableValidator::class, DecisionTableValidatorInterface::class));
		$this->assertTrue(is_subclass_of(DecisionTableValidator::class, $former));
	}//end testTheValidatorKeepsTheFormerContractName()

	/**
	 * The contract lives in the Kernel contracts, is bound to the validator and keeps its one method.
	 *
	 * @return void
	 */
	public function testTheContractIsAKernelContractBoundToTheValidator(): void {
		$contract = new ReflectionClass(DecisionTableValidatorInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts', $contract->getNamespaceName());
		$this->assertSame(['validate'], $methods);
		$this->assertSame(DecisionTableValidator::class, ProcessesServiceBindings::BINDINGS[DecisionTableValidatorInterface::class] ?? null);
	}//end testTheContractIsAKernelContractBoundToTheValidator()
}//end class
