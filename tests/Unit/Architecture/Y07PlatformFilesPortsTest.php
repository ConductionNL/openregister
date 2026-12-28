<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCA\OpenRegister\Kernel\Contracts\Files\RiskLevelMetadataInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The Platform callers of Files reach it through lib/Kernel/Contracts/Files/ (wave 6 package Y07).
 *
 * Application names only the Files area's small entry, FilesBootstrap, which calls the area's own
 * registrar; the registrar registers the Files mappers itself,
 * and the risk-level repair step asks the Kernel port RiskLevelMetadataInterface.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/files.md
 */
final class Y07PlatformFilesPortsTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	/**
	 * Application no longer names FilesMapperRegistrar or FilesRegistrar; it reaches the registrar through FilesBootstrap, which registers the mappers once.
	 *
	 * @return void
	 */
	public function testFilesRegistersItsOwnMappers(): void {
		$application = (string) file_get_contents(filename: self::LIB . 'AppInfo/Application.php');
		$this->assertStringNotContainsString(needle: 'FilesMapperRegistrar', haystack: $application);
		$this->assertStringContainsString(needle: 'FilesBootstrap::register(context: $context);', haystack: $application);
		$this->assertStringNotContainsString(needle: 'FilesRegistrar', haystack: $application);

		$entry = (string) file_get_contents(filename: self::LIB . 'Files/FilesBootstrap.php');
		$this->assertStringContainsString(needle: 'FilesRegistrar::register(context: $context);', haystack: $entry);

		$files = (string) file_get_contents(filename: self::LIB . 'Files/FilesRegistrar.php');
		$this->assertSame(expected: 1, actual: substr_count(haystack: $files, needle: '(new FilesMapperRegistrar())->register(context: $context);'));
	}//end testFilesRegistersItsOwnMappers()

	/**
	 * The repair step types against the Kernel port, which Files binds to RiskLevelService.
	 *
	 * @return void
	 */
	public function testTheRepairStepAsksTheKernelRiskLevelPort(): void {
		$repair = (string) file_get_contents(filename: self::LIB . 'Repair/RegisterRiskLevelMetadata.php');
		$this->assertStringContainsString(needle: 'use OCA\\OpenRegister\\Kernel\\Contracts\\Files\\RiskLevelMetadataInterface;', haystack: $repair);
		$this->assertStringNotContainsString(needle: 'OCA\\OpenRegister\\Files\\', haystack: $repair);

		$this->assertSame(expected: RiskLevelService::class, actual: FilesRegistrar::BINDINGS[RiskLevelMetadataInterface::class]);
		$this->assertTrue(condition: (new ReflectionClass(objectOrClass: RiskLevelService::class))->implementsInterface(interface: RiskLevelMetadataInterface::class));
	}//end testTheRepairStepAsksTheKernelRiskLevelPort()
}//end class
