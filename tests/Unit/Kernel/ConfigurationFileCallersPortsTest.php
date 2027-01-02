<?php

/**
 * Configuration's import, seed, example-set and export code, and the register folder repair, reach file storage through ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Files\Service\File\Pdf\Fallback\NcOfficeConverterInterface;
use OCA\OpenRegister\Files\Service\File\RegisterFolderProvisionerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\OfficeDocumentConversionInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RegisterFolderProvisioningInterface;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\SeedRelatedItems;
use OCA\OpenRegister\Service\Export\ExportServiceOutput;
use OCA\OpenRegister\Service\Export\Odt\OfficeHtmlPdfConverter;
use OCA\OpenRegister\Service\FileService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Each setter and constructor parameter is typed against the port; what the container gave before still fits.
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedItems::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExportService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Export\Odt\OfficeHtmlPdfConverter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ConfigurationFileCallersPortsTest extends TestCase {

	/**
	 * Method => [parameter, the port it takes, the class the container handed out before].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function parameters(): array {
		return [
			'import file writer' => [ImportHandler::class, 'setFileService', StoredFileWriterInterface::class, FileService::class],
			'import folder provisioner' => [ImportHandler::class, 'setRegisterFolderProvisioner', RegisterFolderProvisioningInterface::class, RegisterFolderProvisionerInterface::class],
			'seed file writer' => [SeedRelatedItems::class, 'useFileService', StoredFileWriterInterface::class, FileService::class],
			'export office conversion' => [ExportServiceOutput::class, '__construct', OfficeDocumentConversionInterface::class, NcOfficeConverterInterface::class],
			'html to pdf office conversion' => [OfficeHtmlPdfConverter::class, '__construct', OfficeDocumentConversionInterface::class, NcOfficeConverterInterface::class],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('parameters')]
	public function testTheParameterTakesThePortAndStaysOptional(string $class, string $method, string $port, string $before): void {
		$found = null;
		foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType && $type->getName() === $port) {
				$found = $parameter;
			}
		}

		$this->assertNotNull($found, $class . '::' . $method . ' takes ' . $port);
		if ($class !== OfficeHtmlPdfConverter::class) {
			$this->assertTrue($found->allowsNull());
		}

		$this->assertTrue(is_subclass_of($before, $port), $before . ' still fits, so the signature only widened');
	}

	public function testNoneNamesAFilesClass(): void {
		$files = [
			'lib/Service/Configuration/ImportHandler.php' => ['Service\\FileService;', 'RegisterFolderProvisionerInterface'],
			'lib/Service/Configuration/SeedRelatedItems.php' => ['Service\\FileWriterInterface'],
			'lib/Service/Configuration/ConfigurationServiceRegistrar.php' => ['Service\\FileService', 'RegisterFolderProvisionerInterface'],
			'lib/Service/Configuration/ConfigurationServiceFactories.php' => ['Service\\FileService', 'RegisterFolderProvisionerInterface'],
			'lib/Service/ExampleSet/ExampleSetFiles.php' => ['Service\\FileService', 'FileService::class'],
			'lib/Service/ExportService.php' => ['NcOfficeConverterInterface'],
			'lib/Service/Export/ExportServiceOutput.php' => ['NcOfficeConverterInterface'],
			'lib/Service/Export/Odt/OfficeHtmlPdfConverter.php' => ['NcOfficeConverterInterface'],
			'lib/Repair/CreateMissingRegisterFolders.php' => ['RegisterFolderProvisionerInterface'],
		];
		foreach ($files as $file => $names) {
			$source = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file);
			foreach ($names as $name) {
				$this->assertStringNotContainsString($name, $source, $file);
			}
		}
	}
}
