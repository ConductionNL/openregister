<?php

/**
 * The aggregation runner role is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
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

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\NamedAggregationInterface;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\CoreServiceBindings;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class AggregationRunnerContractTest extends TestCase {

	/**
	 * The runner implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheRunnerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Aggregation\\AggregationRunnerInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(AggregationRunner::class, AggregationRunnerInterface::class));
		$this->assertTrue(is_subclass_of(AggregationRunner::class, $former));
	}//end testTheRunnerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, extends the named aggregation port, adds only
	 * its two own calls, and Core binds it to the runner.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheRunner(): void {
		$contract = new ReflectionClass(AggregationRunnerInterface::class);
		$own      = array_values(
			array_filter(
				$contract->getMethods(),
				static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === AggregationRunnerInterface::class
			)
		);
		$names    = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $own);
		sort($names);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertTrue($contract->isSubclassOf(NamedAggregationInterface::class));
		$this->assertSame(['findSchema', 'runAdhocByRef'], $names);
		$this->assertSame(AggregationRunner::class, CoreServiceBindings::BINDINGS[AggregationRunnerInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheRunner()
}//end class
