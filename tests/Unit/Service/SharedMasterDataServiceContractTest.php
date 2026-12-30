<?php

/**
 * The shared master data service is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\AppInfo\ClassAliasMap;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedMasterDataServiceInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\SharedMasterDataService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
#[UsesClass(ClassAliasMap::class)]
class SharedMasterDataServiceContractTest extends TestCase {

	/**
	 * The shared master data service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\SharedMasterDataServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SharedMasterDataService::class, SharedMasterDataServiceInterface::class));
		$this->assertTrue(is_subclass_of(SharedMasterDataService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the service and keeps its four methods.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(SharedMasterDataServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['assertWritable', 'clearCache', 'holdersForResource', 'sharedIds'], $methods);
		$this->assertSame(
			SharedMasterDataService::class,
			CoreServiceBindings::BINDINGS[SharedMasterDataServiceInterface::class] ?? null
		);
	}//end testTheContractIsACoreContractBoundToTheService()
}//end class
