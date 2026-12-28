<?php

/**
 * DocumentStorePortTest: Files reaches Core's document store only through its port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Files\Service\File\ObjectFileMigrationSettings;
use OCA\OpenRegister\Kernel\Contracts\Core\DocumentStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\DocumentStoreRootInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\File\DocumentStore;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The file settings and the object file migration type against DocumentStoreInterface,
 * which Core binds to DocumentStore in its own map.
 */
class DocumentStorePortTest extends TestCase {

	public function testCoreBindsThePortToTheDocumentStore(): void {
		$this->assertSame(DocumentStore::class, CoreServiceBindings::bindings()[DocumentStoreInterface::class]);
		$this->assertSame(DocumentStore::class, CoreServiceBindings::bindings()[DocumentStoreRootInterface::class]);
		$this->assertTrue(is_subclass_of(DocumentStore::class, DocumentStoreInterface::class));
	}//end testCoreBindsThePortToTheDocumentStore()

	public function testTheConstantsKeepTheirValues(): void {
		$this->assertSame('openregister', DocumentStore::ACCOUNT);
		$this->assertSame('object_files_move_done', DocumentStore::MOVE_DONE_KEY);
		$this->assertSame('Open Registers', DocumentStoreInterface::DEFAULT_ROOT);
	}//end testTheConstantsKeepTheirValues()

	public function testFilesCallersTypeAgainstThePort(): void {
		foreach ([FileSettingsControllerServices::class, ObjectFileMigrationSettings::class] as $class) {
			$types = [];
			foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
				$types[$parameter->getName()] = ltrim((string)$parameter->getType(), '?');
			}

			$this->assertSame(DocumentStoreInterface::class, $types['documentStore'], $class);
		}
	}//end testFilesCallersTypeAgainstThePort()

	public function testTheMigrationSettingsCarryAnyImplementation(): void {
		$store = $this->createMock(DocumentStoreInterface::class);
		$store->method('root')->willReturn('Elsewhere');

		$settings = new ObjectFileMigrationSettings(
			$this->createMock(\OCP\IAppConfig::class),
			$this->createMock(\OCP\Encryption\IManager::class),
			$this->createMock(\OCP\IConfig::class),
			$store
		);

		$this->assertSame('Elsewhere', $settings->documentStore->root());
	}//end testTheMigrationSettingsCarryAnyImplementation()
}//end class
