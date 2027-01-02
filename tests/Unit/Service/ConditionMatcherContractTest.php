<?php

/**
 * The condition matcher is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\CoreServiceBindings;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class ConditionMatcherContractTest extends TestCase {

	/**
	 * The matcher implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheMatcherKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\ConditionMatcherInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(ConditionMatcher::class, ConditionMatcherInterface::class));
		$this->assertTrue(is_subclass_of(ConditionMatcher::class, $former));
	}//end testTheMatcherKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the matcher and keeps its methods and tokens.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheMatcher(): void {
		$contract = new ReflectionClass(ConditionMatcherInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(
			['filterOrganisationMatchForCreate', 'namesUnknownMetadata', 'objectMatchesConditions', 'resolveDynamicValue'],
			$methods
		);
		$this->assertContains('$organisation', ConditionMatcherInterface::ORGANISATION_TOKENS);
		$this->assertSame(ConditionMatcher::class, CoreServiceBindings::BINDINGS[ConditionMatcherInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheMatcher()
}//end class
