<?php

/**
 * The file and object vectorization strategy roles are contracts the Core area offers, and their former names still work.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Vectorization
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

namespace OCA\OpenRegister\Tests\Unit\Service\Vectorization;

use OCA\OpenRegister\Kernel\Contracts\Core\FileVectorizationStrategyInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectVectorizationStrategyInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\VectorizationStrategyInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Vectorization\Strategies\FileVectorizationStrategy;
use OCA\OpenRegister\Service\Vectorization\Strategies\ObjectVectorizationStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class VectorizationStrategyContractsTest extends TestCase {

	/**
	 * Each contract with its former name and the strategy class that implements it.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: class-string}>
	 */
	public static function contracts(): array {
		return [
			'file'   => [
				FileVectorizationStrategyInterface::class,
				'OCA\\OpenRegister\\Service\\Vectorization\\Strategies\\FileVectorizationStrategyInterface',
				FileVectorizationStrategy::class,
			],
			'object' => [
				ObjectVectorizationStrategyInterface::class,
				'OCA\\OpenRegister\\Service\\Vectorization\\Strategies\\ObjectVectorizationStrategyInterface',
				ObjectVectorizationStrategy::class,
			],
		];
	}//end contracts()

	/**
	 * The strategy implements the contract under its new and its former name.
	 *
	 * @param class-string $contract The contract in the Core contracts.
	 * @param string       $former   The contract's former name.
	 * @param class-string $strategy The strategy that implements it.
	 *
	 * @return void
	 */
	#[DataProvider('contracts')]
	public function testTheStrategyKeepsTheFormerContractName(string $contract, string $former, string $strategy): void {
		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of($strategy, $contract));
		$this->assertTrue(is_subclass_of($strategy, $former));
	}//end testTheStrategyKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, extends the shared strategy contract without
	 * adding calls of its own, and Core binds it to its strategy.
	 *
	 * @param class-string $contract The contract in the Core contracts.
	 * @param string       $former   The contract's former name.
	 * @param class-string $strategy The strategy that implements it.
	 *
	 * @return void
	 */
	#[DataProvider('contracts')]
	public function testTheContractIsACoreContractBoundToItsStrategy(string $contract, string $former, string $strategy): void {
		$reflection = new ReflectionClass($contract);
		$own        = array_filter(
			$reflection->getMethods(),
			static fn ($method): bool => $method->getDeclaringClass()->getName() === $contract
		);

		$this->assertNotSame($former, $contract);
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $reflection->getNamespaceName());
		$this->assertTrue($reflection->isSubclassOf(VectorizationStrategyInterface::class));
		$this->assertSame([], array_values($own));
		$this->assertSame($strategy, CoreServiceBindings::BINDINGS[$contract] ?? null);
	}//end testTheContractIsACoreContractBoundToItsStrategy()
}//end class
