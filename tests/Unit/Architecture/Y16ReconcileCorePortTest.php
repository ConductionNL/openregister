<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Command\ReconcileMagicTablesCommand;
use OCA\OpenRegister\Command\Support\SchemaColumnDriftPass;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableReconcileInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The Configuration callers of Core reach it through lib/Kernel/Contracts/Core/ (wave 6 package Y16, second slice).
 *
 * The `openregister:tables:reconcile` command and its schema column pass ask the Kernel port
 * ObjectTableReconcileInterface, which Core's MagicMapperInterface extends and DbRegistrar binds
 * to MagicMapper.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
final class Y16ReconcileCorePortTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	/**
	 * The command and the schema pass type against the Kernel port and name no Core mapper interface.
	 *
	 * @return void
	 */
	public function testTheReconcileCallersAskTheKernelPort(): void {
		foreach (['Command/ReconcileMagicTablesCommand.php', 'Command/Support/SchemaColumnDriftPass.php'] as $file) {
			$source = (string) file_get_contents(filename: self::LIB . $file);
			$this->assertStringContainsString(
				needle: 'use OCA\\OpenRegister\\Kernel\\Contracts\\Core\\ObjectTableReconcileInterface;',
				haystack: $source,
				message: $file
			);
			$this->assertStringNotContainsString(needle: 'MagicMapperInterface', haystack: $source, message: $file);
		}

		$command = (new ReflectionClass(objectOrClass: ReconcileMagicTablesCommand::class))->getConstructor();
		$this->assertNotNull(actual: $command);
		$this->assertSame(expected: ObjectTableReconcileInterface::class, actual: (string) $command->getParameters()[1]->getType());

		$pass = (new ReflectionClass(objectOrClass: SchemaColumnDriftPass::class))->getConstructor();
		$this->assertNotNull(actual: $pass);
		$this->assertSame(expected: ObjectTableReconcileInterface::class, actual: (string) $pass->getParameters()[1]->getType());
	}//end testTheReconcileCallersAskTheKernelPort()

	/**
	 * The magic mapper is the port's implementation, and Core binds the port to it.
	 *
	 * @return void
	 */
	public function testCoreBindsThePortToTheMagicMapper(): void {
		$mapperInterface = new ReflectionClass(objectOrClass: MagicMapperInterface::class);
		$this->assertTrue(condition: $mapperInterface->isSubclassOf(class: ObjectTableReconcileInterface::class));
		$mapper = new ReflectionClass(objectOrClass: MagicMapper::class);
		$this->assertTrue(condition: $mapper->implementsInterface(interface: ObjectTableReconcileInterface::class));

		$bindings = (string) file_get_contents(filename: self::LIB . 'Db/DbRegistrar.php');
		$this->assertStringContainsString(
			needle: '\\OCA\\OpenRegister\\Kernel\\Contracts\\Core\\ObjectTableReconcileInterface::class => MagicMapper::class',
			haystack: $bindings
		);
	}//end testCoreBindsThePortToTheMagicMapper()
}//end class
