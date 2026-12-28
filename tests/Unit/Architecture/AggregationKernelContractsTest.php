<?php

/**
 * The aggregation cache and the timeseries request validator are reached through Kernel contracts.
 *
 * Core's aggregation runner and GraphQL aggregation resolver, and the Processes cache
 * invalidation listener, type against lib/Kernel/Contracts/ instead of interfaces that sat in
 * Search's own directory. Search implements both contracts and binds them in its own map, so the
 * same instances resolve. A missing binding is a runtime 500 no other unit test sees, so this
 * test pins the implementation, the binding and the callers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\AggregationCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TimeseriesRequestValidatorInterface;
use OCA\OpenRegister\Listener\AggregationCacheInvalidationListener;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\GraphQL\ListAggregations;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

#[CoversNothing]
final class AggregationKernelContractsTest extends TestCase {

	/**
	 * Contract => the Search class that implements it.
	 *
	 * @return array<string, array{class-string, class-string}>
	 */
	public static function contracts(): array {
		return [
			'aggregation cache' => [AggregationCacheInterface::class, AggregationCache::class],
			'timeseries request validator' => [TimeseriesRequestValidatorInterface::class, TimeseriesRequestValidator::class],
		];
	}//end contracts()

	/**
	 * Search implements each contract and binds it to that class in its own map.
	 *
	 * @param class-string $contract       The Kernel contract.
	 * @param class-string $implementation The Search class.
	 *
	 * @return void
	 */
	#[DataProvider('contracts')]
	public function testSearchImplementsAndBindsTheContract(string $contract, string $implementation): void {
		$this->assertTrue(is_subclass_of($implementation, $contract), "$implementation implements $contract");

		$map = (new ReflectionClass(SearchWiring::class))->getReflectionConstants();
		$bound = false;
		foreach ($map as $constant) {
			$value = $constant->getValue();
			if (is_array($value) === true && ($value[$contract] ?? null) === $implementation) {
				$bound = true;
			}
		}

		$this->assertTrue($bound, "SearchWiring binds $contract to $implementation");
	}//end testSearchImplementsAndBindsTheContract()

	/**
	 * Caller => [constructor parameter, the contract it types against].
	 *
	 * @return array<string, array{class-string, string, class-string}>
	 */
	public static function callers(): array {
		return [
			'aggregation runner' => [AggregationRunner::class, 'cache', AggregationCacheInterface::class],
			'cache invalidation listener' => [AggregationCacheInvalidationListener::class, 'cache', AggregationCacheInterface::class],
			'GraphQL aggregations' => [ListAggregations::class, 'validator', TimeseriesRequestValidatorInterface::class],
		];
	}//end callers()

	/**
	 * Each caller's constructor asks for the Kernel contract.
	 *
	 * @param class-string $caller    The calling class.
	 * @param string       $parameter The constructor parameter.
	 * @param class-string $contract  The contract it must type against.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesAgainstTheContract(string $caller, string $parameter, string $contract): void {
		$constructor = (new ReflectionClass($caller))->getConstructor();
		$this->assertNotNull($constructor);

		$type = null;
		foreach ($constructor->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$type = $candidate->getType();
			}
		}

		$this->assertInstanceOf(ReflectionNamedType::class, $type, "$caller::__construct() has a typed \$$parameter");
		$this->assertSame($contract, $type->getName());
	}//end testCallerTypesAgainstTheContract()
}//end class
