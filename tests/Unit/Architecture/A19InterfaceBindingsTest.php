<?php

/**
 * Role interfaces next to top-level Service classes are implemented and bound.
 *
 * FileService had 27 files naming it, ConfigurationServiceInterface 19 and
 * DeepLinkRegistryServiceInterface 12. Their callers now type against narrow
 * role interfaces that the class implements and ContractBindings aliases to it;
 * the original interface extends its roles. A missing alias is a runtime 500
 * that no other unit test sees, so this test pins each binding.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\ConfigurationServiceInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkRegistryServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\DeepLinkResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Service\FileFolderServiceInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCA\OpenRegister\Service\FileReaderInterface;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class A19InterfaceBindingsTest extends TestCase {

	/**
	 * Interface => the class it is bound to.
	 *
	 * @var array<class-string, class-string>
	 */
	private const BOUND = [
		AppConfigurationImporterInterface::class => ConfigurationService::class,
		ConfigurationTransferInterface::class => ConfigurationService::class,
		DeepLinkResolverInterface::class => DeepLinkRegistryService::class,
		FileFolderServiceInterface::class => FileService::class,
		FileHandlerSupportInterface::class => FileService::class,
		FileReaderInterface::class => FileService::class,
		FileWriterInterface::class => FileService::class,
		ObjectFilesInterface::class => FileService::class,
	];

	/**
	 * Interface => the role interfaces it extends.
	 *
	 * @var array<class-string, list<class-string>>
	 */
	private const EXTENDS = [
		ConfigurationServiceInterface::class => [ConfigurationTransferInterface::class],
		ConfigurationTransferInterface::class => [AppConfigurationImporterInterface::class],
		DeepLinkRegistryServiceInterface::class => [DeepLinkResolverInterface::class],
		FileServiceInterface::class => [ObjectFilesInterface::class, FileReaderInterface::class, FileWriterInterface::class, FileFolderServiceInterface::class],
		ObjectFilesInterface::class => [StoredFileReaderInterface::class, StoredFileWriterInterface::class],
		FileHandlerSupportInterface::class => [ObjectFilesInterface::class, FileFolderServiceInterface::class],
	];

	/**
	 * One case per bound interface.
	 *
	 * @return array<string, array{class-string, class-string}>
	 */
	public static function bound(): array {
		$cases = [];
		foreach (self::BOUND as $contract => $class) {
			$cases[$contract] = [$contract, $class];
		}

		return $cases;
	}//end bound()

	/**
	 * One case per extending interface.
	 *
	 * @return array<string, array{class-string, list<class-string>}>
	 */
	public static function extending(): array {
		$cases = [];
		foreach (self::EXTENDS as $contract => $parents) {
			$cases[$contract] = [$contract, $parents];
		}

		return $cases;
	}//end extending()

	/**
	 * The class implements the interface and a binding map aliases it (through the Kernel port, for Core's role).
	 *
	 * @param class-string $contract The interface.
	 * @param class-string $class    The class.
	 *
	 * @return void
	 */
	#[DataProvider('bound')]
	public function testTheInterfaceIsImplementedAndBound(string $contract, string $class): void {
		$this->assertTrue(interface_exists(interface: $contract), $contract . ' exists');
		$this->assertContains($contract, class_implements(object_or_class: $class), $class . ' implements ' . $contract);
		// Core resolves ObjectFilesInterface in ServiceRegistrar through the Kernel stored-file port (pinned in
		// FilesBindsFileServiceContractsTest); every other contract is a map entry.
		$maps   = ContractBindings::bindings() + FilesServiceBindings::BINDINGS + FilesRegistrar::bindings() + IntegrationWiring::bindings()
			+ [ObjectFilesInterface::class => StoredFileWriterInterface::class];
		$target = $maps[$contract] ?? null;
		while ($target !== null && isset($maps[$target]) === true) {
			$target = $maps[$target];
		}

		$this->assertSame($class, $target, $contract . ' is bound');
	}//end testTheInterfaceIsImplementedAndBound()

	/**
	 * The interface extends its role interfaces, so existing callers keep every method.
	 *
	 * @param class-string       $contract The interface.
	 * @param list<class-string> $parents  The role interfaces.
	 *
	 * @return void
	 */
	#[DataProvider('extending')]
	public function testTheInterfaceExtendsItsRoles(string $contract, array $parents): void {
		foreach ($parents as $parent) {
			$this->assertContains($parent, class_implements(object_or_class: $contract), $contract . ' extends ' . $parent);
		}
	}//end testTheInterfaceExtendsItsRoles()
}//end class
