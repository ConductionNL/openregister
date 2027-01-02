<?php

/**
 * The storage migration service is a contract the Configuration area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Configuration\MigrationServiceInterface;
use OCA\OpenRegister\Service\BlobStorageMigrationInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\MagicTableMigrationInterface;
use OCA\OpenRegister\Service\MigrationService;
use OCA\OpenRegister\Service\StorageMigrationStatusInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class MigrationServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\MigrationServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(MigrationService::class, MigrationServiceInterface::class));
		$this->assertTrue(is_subclass_of(MigrationService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Configuration contracts, extends its three roles and is bound to the service.
	 *
	 * @return void
	 */
	public function testTheContractIsAConfigurationContractBoundToTheService(): void {
		$contract = new ReflectionClass(MigrationServiceInterface::class);
		$roles    = $contract->getInterfaceNames();
		sort($roles);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Configuration', $contract->getNamespaceName());
		$this->assertSame(
			[BlobStorageMigrationInterface::class, MagicTableMigrationInterface::class, StorageMigrationStatusInterface::class],
			$roles
		);
		$this->assertSame(MigrationService::class, ContractBindings::bindings()[MigrationServiceInterface::class] ?? null);
	}//end testTheContractIsAConfigurationContractBoundToTheService()
}//end class
