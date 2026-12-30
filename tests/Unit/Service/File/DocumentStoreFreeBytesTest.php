<?php

/**
 * DocumentStore: free space of a node that is no folder, and of a storage that cannot say.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentStore;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentStore::class)]
class DocumentStoreFreeBytesTest extends TestCase {

	/**
	 * Free space is known only for a folder whose storage answers.
	 *
	 * @return void
	 */
	public function testFreeSpaceIsKnownOnlyForAnAnsweringFolder(): void {
		$freeBytes = new ReflectionMethod(DocumentStore::class, 'freeBytes');

		$this->assertNull($freeBytes->invoke(null, $this->createMock(File::class)));

		$unavailable = $this->createMock(Folder::class);
		$unavailable->method('getFreeSpace')->willThrowException(new RuntimeException('external storage offline'));
		$this->assertNull($freeBytes->invoke(null, $unavailable));

		$answering = $this->createMock(Folder::class);
		$answering->method('getFreeSpace')->willReturn(5000000);
		$this->assertSame(5000000, $freeBytes->invoke(null, $answering));
	}//end testFreeSpaceIsKnownOnlyForAnAnsweringFolder()
}//end class
