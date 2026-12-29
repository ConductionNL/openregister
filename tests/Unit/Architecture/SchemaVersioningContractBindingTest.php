<?php

declare(strict_types=1);

/**
 * Configuration reaches the schema versioning service only through its Kernel contracts.
 *
 * ImportHandler and ConfigurationServiceFactories used to name the Core class
 * SchemaVersioningService, which made it exposed code of Core. They now type against
 * the Kernel contract SchemaVersioningInterface (the classifier and changelog roles in
 * one), and Core binds that contract to the service, so the container still hands the
 * import the same service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaVersioningInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use PHPUnit\Framework\TestCase;

final class SchemaVersioningContractBindingTest extends TestCase {

	/**
	 * The Configuration files that used to name the service.
	 *
	 * @var list<string>
	 */
	private const CONFIGURATION_CALLERS = [
		'Service/Configuration/ImportHandler.php',
		'Service/Configuration/ConfigurationServiceFactories.php',
	];

	/**
	 * Core binds the versioning contract to the versioning service.
	 *
	 * @return void
	 */
	public function testCoreBindsTheVersioningContractToTheService(): void {
		$this->assertArrayHasKey(SchemaVersioningInterface::class, CoreServiceBindings::BINDINGS);
		$this->assertSame(SchemaVersioningService::class, CoreServiceBindings::BINDINGS[SchemaVersioningInterface::class]);
	}//end testCoreBindsTheVersioningContractToTheService()

	/**
	 * The bound service answers the contract, and through it both roles the import needs.
	 *
	 * @return void
	 */
	public function testTheServiceImplementsBothContracts(): void {
		$implemented = class_implements(SchemaVersioningService::class);

		$this->assertContains(SchemaVersioningInterface::class, $implemented);
		$this->assertContains(SchemaChangeClassifierInterface::class, $implemented);
		$this->assertContains(SchemaChangelogInterface::class, $implemented);
	}//end testTheServiceImplementsBothContracts()

	/**
	 * No Configuration caller names the Core class any more.
	 *
	 * @return void
	 */
	public function testConfigurationNoLongerNamesTheService(): void {
		foreach (self::CONFIGURATION_CALLERS as $file) {
			$source = (string) file_get_contents(__DIR__ . '/../../../lib/' . $file);

			$this->assertStringNotContainsString('SchemaVersioningService::class', $source, $file);
			$this->assertStringNotContainsString('Service\\Schema\\SchemaVersioningService', $source, $file);
		}
	}//end testConfigurationNoLongerNamesTheService()
}//end class
