<?php

/**
 * FileServiceState holds the state FileService keeps; the service reaches it through the trait.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\FileServiceState;
use OCA\OpenRegister\Service\FileService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * FileService takes its handler properties and the service-wiring list from the trait.
 */
#[CoversNothing]
final class FileServiceStateTest extends TestCase {

	/**
	 * FileService uses the trait.
	 *
	 * @return void
	 */
	public function testFileServiceUsesTheStateTrait(): void {
		$this->assertContains(needle: FileServiceState::class, haystack: class_uses(object_or_class: FileService::class));
	}//end testFileServiceUsesTheStateTrait()

	/**
	 * Every handler named in the wiring list is a property the service holds, or setFileService() is called on nothing.
	 *
	 * @return void
	 */
	public function testEveryHandlerNeedingTheServiceIsAProperty(): void {
		$service  = new ReflectionClass(objectOrClass: FileService::class);
		$handlers = $service->getReflectionConstant(name: 'HANDLERS_NEEDING_SERVICE')->getValue();

		$this->assertNotSame(expected: [], actual: $handlers);
		foreach ($handlers as $name) {
			$this->assertTrue(condition: $service->hasProperty(name: $name), message: $name . ' is a property of FileService');
		}
	}//end testEveryHandlerNeedingTheServiceIsAProperty()

	/**
	 * The per-request folder-access cache starts empty.
	 *
	 * @return void
	 */
	public function testTheFolderAccessCacheStartsEmpty(): void {
		$service = (new ReflectionClass(objectOrClass: FileService::class))->newInstanceWithoutConstructor();
		$cache   = (new ReflectionClass(objectOrClass: FileService::class))->getProperty(name: 'folderAccessRevalidationCache');

		$this->assertSame(expected: [], actual: $cache->getValue(object: $service));
	}//end testTheFolderAccessCacheStartsEmpty()
}//end class
