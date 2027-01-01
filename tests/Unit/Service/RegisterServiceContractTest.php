<?php

/**
 * The register service and its three roles are contracts the Core area offers, and their former names still work.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceListInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceWriterInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\RegisterService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The register service contracts sit in the Core contracts under both names.
 */
#[CoversNothing]
class RegisterServiceContractTest extends TestCase {

	/**
	 * Each contract with its former name under lib/Service.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function contracts(): array {
		return [
			'port'   => [RegisterServiceInterface::class, 'OCA\\OpenRegister\\Service\\RegisterServiceInterface'],
			'list'   => [RegisterServiceListInterface::class, 'OCA\\OpenRegister\\Service\\RegisterServiceListInterface'],
			'reader' => [RegisterServiceReaderInterface::class, 'OCA\\OpenRegister\\Service\\RegisterServiceReaderInterface'],
			'writer' => [RegisterServiceWriterInterface::class, 'OCA\\OpenRegister\\Service\\RegisterServiceWriterInterface'],
		];
	}//end contracts()

	/**
	 * The register service implements each contract under its new and its former name.
	 *
	 * @param class-string $contract The contract's new name.
	 * @param string       $former   The contract's former name.
	 *
	 * @return void
	 */
	#[DataProvider('contracts')]
	public function testTheServiceKeepsTheFormerContractName(string $contract, string $former): void {
		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(RegisterService::class, $contract));
		$this->assertTrue(is_subclass_of(RegisterService::class, $former));
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', (new ReflectionClass($contract))->getNamespaceName());
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The port keeps its seven methods and is bound to the register service.
	 *
	 * @return void
	 */
	public function testThePortIsBoundToTheService(): void {
		$methods = array_map(
			static fn ($method): string => $method->getName(),
			(new ReflectionClass(RegisterServiceInterface::class))->getMethods()
		);
		sort($methods);

		$this->assertSame(['createFromArray', 'delete', 'find', 'findAll', 'getSchemaObjectCounts', 'searchRegisters', 'updateFromArray'], $methods);
		$this->assertSame(RegisterService::class, CoreServiceBindings::BINDINGS[RegisterServiceInterface::class] ?? null);
	}//end testThePortIsBoundToTheService()
}//end class
