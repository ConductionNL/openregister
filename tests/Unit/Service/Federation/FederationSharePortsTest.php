<?php

/**
 * Federation reaches the share checks through their Kernel ports (Y52).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareCreatorCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareGrantorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Federation\ShareCreatorCheck;
use OCA\OpenRegister\Service\Federation\ShareGrantor;
use OCA\OpenRegister\Service\Federation\ShareLifetime;
use OCA\OpenRegister\Service\FederationShareService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Each port is bound to the Core class that implements it, and
 * FederationShareService takes the ports, not the classes.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
class FederationSharePortsTest extends TestCase {

	/**
	 * The ports and the classes behind them.
	 *
	 * @return array<string, array{class-string, class-string}>
	 */
	public static function ports(): array {
		return [
			'grantor' => [FederationShareGrantorInterface::class, ShareGrantor::class],
			'creator check' => [FederationShareCreatorCheckInterface::class, ShareCreatorCheck::class],
			'lifetime' => [FederationShareLifetimeInterface::class, ShareLifetime::class],
		];
	}//end ports()

	/**
	 * Core's map binds the port to the class, and the class implements it.
	 *
	 * @param class-string $port  The Kernel port.
	 * @param class-string $class The Core class.
	 *
	 * @return void
	 */
	#[DataProvider('ports')]
	public function testThePortIsBoundToItsCoreClass(string $port, string $class): void {
		self::assertSame($class, CoreServiceBindings::BINDINGS[$port] ?? null);
		self::assertContains($port, class_implements($class));
	}//end testThePortIsBoundToItsCoreClass()

	/**
	 * The federation service is typed against the ports.
	 *
	 * @return void
	 */
	public function testTheFederationServiceTakesThePorts(): void {
		$types = [];
		foreach ((new ReflectionMethod(FederationShareService::class, '__construct'))->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType) {
				$types[$parameter->getName()] = $type->getName();
			}
		}

		self::assertSame(FederationShareGrantorInterface::class, $types['grantor']);
		self::assertSame(FederationShareCreatorCheckInterface::class, $types['creatorCheck']);
		self::assertSame(FederationShareLifetimeInterface::class, $types['lifetime']);
	}//end testTheFederationServiceTakesThePorts()
}//end class
