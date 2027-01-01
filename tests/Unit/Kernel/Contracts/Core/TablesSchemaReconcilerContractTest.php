<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Tables schema reconciler is a Core contract: the sync command and the
 * repair step name it in lib/Kernel/Contracts/Core, TablesSchemaSyncService
 * implements it, the object-source wiring binds it, and the former name
 * still resolves to the same interface.
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaReconcilerInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring;
use OCA\OpenRegister\Service\ObjectSource\TablesSchemaSyncService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
final class TablesSchemaReconcilerContractTest extends TestCase {
	public function testTheContractLivesInTheCoreContractsNamespace(): void {
		$contract = new ReflectionClass(TablesSchemaReconcilerInterface::class);

		$this->assertTrue($contract->isInterface());
		$this->assertSame('OCA\OpenRegister\Kernel\Contracts\Core', $contract->getNamespaceName());
		$this->assertSame(['reconcile', 'retireByTableId'], get_class_methods(TablesSchemaReconcilerInterface::class));
	}

	public function testTheSyncServiceImplementsItAndTheWiringBindsIt(): void {
		$this->assertTrue(is_a(TablesSchemaSyncService::class, TablesSchemaReconcilerInterface::class, true));
		$this->assertSame(
			TablesSchemaSyncService::class,
			ObjectSourceWiring::BINDINGS[TablesSchemaReconcilerInterface::class]
		);
	}

	public function testTheFormerNameResolvesToTheContract(): void {
		$formerName = 'OCA\OpenRegister\Service\ObjectSource\TablesSchemaReconcilerInterface';

		$this->assertTrue(interface_exists($formerName));
		$this->assertSame(
			TablesSchemaReconcilerInterface::class,
			(new ReflectionClass($formerName))->getName()
		);
		$this->assertArrayNotHasKey($formerName, ObjectSourceWiring::BINDINGS);
	}
}
