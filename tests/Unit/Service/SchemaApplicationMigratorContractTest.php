<?php

/**
 * The schema application migrator is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMigratorInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\SchemaApplicationMigrator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class SchemaApplicationMigratorContractTest extends TestCase {

	/**
	 * The migrator implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheMigratorKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\SchemaApplicationMigratorInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SchemaApplicationMigrator::class, SchemaApplicationMigratorInterface::class));
		$this->assertTrue(is_subclass_of(SchemaApplicationMigrator::class, $former));
	}//end testTheMigratorKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the migrator and keeps its three methods.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheMigrator(): void {
		$contract = new ReflectionClass(SchemaApplicationMigratorInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['collidingSlugs', 'countFor', 'migrate'], $methods);
		$this->assertSame(SchemaApplicationMigrator::class, ContractBindings::bindings()[SchemaApplicationMigratorInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheMigrator()
}//end class
