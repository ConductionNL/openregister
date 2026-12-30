<?php

/**
 * FilePropertyHandler: an array without any file property is no file object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler::class)]
final class FilePropertyHandlerFileObjectPropertyTest extends TestCase {

	/**
	 * Only a non-null file property counts.
	 *
	 * @return void
	 */
	public function testOnlyANonNullFilePropertyCounts(): void {
		$handler = (new \ReflectionClass(FilePropertyHandler::class))->newInstanceWithoutConstructor();
		$method  = new \ReflectionMethod(FilePropertyHandler::class, 'hasFileObjectProperty');

		$this->assertFalse($method->invoke($handler, ['id' => null, 'name' => 'x']));
		$this->assertTrue($method->invoke($handler, ['path' => '/a.pdf']));
	}//end testOnlyANonNullFilePropertyCounts()
}//end class
