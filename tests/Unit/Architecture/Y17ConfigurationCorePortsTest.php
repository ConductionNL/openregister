<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Command\RotateTenantKeyCommand;
use OCA\OpenRegister\Kernel\Contracts\Core\TenantKeyRotationInterface;
use OCA\OpenRegister\Service\TenantKeyService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The Configuration callers of Core reach it through lib/Kernel/Contracts/Core/ (wave 6 package Y17, first slice).
 *
 * The occ key-rotation command asks the Kernel port TenantKeyRotationInterface, which Core's
 * ComplianceServiceBindings binds to TenantKeyService.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
final class Y17ConfigurationCorePortsTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	/**
	 * The command types against the Kernel port and names no Core service.
	 *
	 * @return void
	 */
	public function testTheRotateCommandAsksTheKernelPort(): void {
		$command = (string) file_get_contents(filename: self::LIB . 'Command/RotateTenantKeyCommand.php');
		$this->assertStringContainsString(needle: 'use OCA\\OpenRegister\\Kernel\\Contracts\\Core\\TenantKeyRotationInterface;', haystack: $command);
		$this->assertStringNotContainsString(needle: 'OCA\\OpenRegister\\Service\\', haystack: $command);

		$constructor = (new ReflectionClass(objectOrClass: RotateTenantKeyCommand::class))->getConstructor();
		$this->assertNotNull(actual: $constructor);
		$this->assertSame(expected: TenantKeyRotationInterface::class, actual: (string) $constructor->getParameters()[0]->getType());
	}//end testTheRotateCommandAsksTheKernelPort()

	/**
	 * Core binds the port to TenantKeyService, which implements it; the old Core interface is gone.
	 *
	 * @return void
	 */
	public function testCoreBindsThePortToTenantKeyService(): void {
		$this->assertTrue(condition: (new ReflectionClass(objectOrClass: TenantKeyService::class))->implementsInterface(interface: TenantKeyRotationInterface::class));
		$this->assertFileDoesNotExist(filename: self::LIB . 'Service/TenantKeyRotationInterface.php');

		$bindings = (string) file_get_contents(filename: self::LIB . 'Service/ComplianceServiceBindings.php');
		$this->assertStringContainsString(
			needle: '\\OCA\\OpenRegister\\Kernel\\Contracts\\Core\\TenantKeyRotationInterface::class => \\OCA\\OpenRegister\\Service\\TenantKeyService::class',
			haystack: $bindings
		);
	}//end testCoreBindsThePortToTenantKeyService()
}//end class
