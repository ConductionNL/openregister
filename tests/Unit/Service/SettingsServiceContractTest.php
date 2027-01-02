<?php

/**
 * The settings service is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Kernel\Contracts\Settings\DeckDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsCacheInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\SettingsValidationInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The settings service contract: its namespace, its own methods, its roles and its binding.
 */
#[CoversNothing]
class SettingsServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\SettingsServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SettingsService::class, SettingsServiceInterface::class));
		$this->assertTrue(is_subclass_of(SettingsService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, keeps its role interfaces and its own two methods, and is bound to the service.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(SettingsServiceInterface::class);
		$own      = array_values(
			array_map(
				static fn ($method): string => $method->getName(),
				array_filter(
					$contract->getMethods(),
					static fn ($method): bool => $method->getDeclaringClass()->getName() === SettingsServiceInterface::class
				)
			)
		);
		sort($own);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['getSettings', 'updateSettings'], $own);
		$this->assertTrue($contract->isSubclassOf(FileSettingsReaderInterface::class));
		$this->assertTrue($contract->isSubclassOf(SettingsCacheInterface::class));
		$this->assertTrue($contract->isSubclassOf(SettingsValidationInterface::class));

		$bindings = json_decode((string) file_get_contents(ContractBindings::MAP_FILE), true);
		$this->assertSame(SettingsService::class, $bindings[SettingsServiceInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheService()

	/**
	 * The cache role is the Kernel settings role, and its former lib/Service name still resolves to it.
	 *
	 * @return void
	 */
	public function testTheCacheRoleIsTheKernelSettingsRole(): void {
		$former = 'OCA\\OpenRegister\\Service\\SettingsCacheInterface';
		$role   = new ReflectionClass(SettingsCacheInterface::class);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Settings', $role->getNamespaceName());
		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SettingsService::class, $former));
		$this->assertTrue((new ReflectionClass(SettingsServiceInterface::class))->isSubclassOf(SettingsCacheInterface::class));
		$this->assertTrue((new ReflectionClass(SettingsServiceInterface::class))->isSubclassOf(DeckDefaultsInterface::class));
		$this->assertTrue(interface_exists('OCA\\OpenRegister\\Service\\SettingsDeckDefaultsInterface'));
		$this->assertTrue(is_subclass_of(SettingsService::class, 'OCA\\OpenRegister\\Service\\SettingsDeckDefaultsInterface'));
	}//end testTheCacheRoleIsTheKernelSettingsRole()
}//end class
