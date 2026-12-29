<?php

/**
 * FileTypeTablesTest: the file type lists are read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\FileInputReader;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyLog;
use OCA\OpenRegister\Service\Object\SaveObject\FileTypeTables;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The MIME map and the common extensions, as the constants they replaced held them.
 */
class FileTypeTablesTest extends TestCase {

	/**
	 * The MIME map equals FileInputReader's old constant, entry for entry and in order.
	 *
	 * @return void
	 */
	public function testTheMimeMapEqualsTheConstantItReplaced(): void {
		$map = FileTypeTables::mimeToExtension();

		$this->assertCount(expectedCount: 43, haystack: $map);
		$hash = hash(algo: 'sha256', data: json_encode(value: $map, flags: JSON_THROW_ON_ERROR));
		$this->assertSame(expected: '1243e370257e2efc141b87d6061b8dd11d7d30001d7edb6776b68f5cb863aa5e', actual: $hash);
	}//end testTheMimeMapEqualsTheConstantItReplaced()

	/**
	 * The common extensions equal FilePropertyHandler's old constant, in order.
	 *
	 * @return void
	 */
	public function testTheCommonExtensionsEqualTheConstantTheyReplaced(): void {
		$extensions = FileTypeTables::commonFileExtensions();

		$this->assertCount(expectedCount: 52, haystack: $extensions);
		$hash = hash(algo: 'sha256', data: json_encode(value: $extensions, flags: JSON_THROW_ON_ERROR));
		$this->assertSame(expected: 'c5c71e10c4e6d98a45daee96bdbbdc806ae5f5df0f3fbd96a0aa2fcc02565d13', actual: $hash);
		$this->assertSame(expected: $extensions, actual: array_values(array_unique($extensions)));
	}//end testTheCommonExtensionsEqualTheConstantTheyReplaced()

	/**
	 * The reader names a stored file by the map, and an unknown type gets bin.
	 *
	 * @return void
	 */
	public function testTheReaderUsesTheMap(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$reader = new FileInputReader(log: new FilePropertyLog(logger: $logger));

		$docx = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
		$this->assertSame(expected: 'docx', actual: $reader->extensionOf(mimeType: $docx));
		$this->assertSame(expected: 'xml', actual: $reader->extensionOf(mimeType: 'text/xml'));
		$this->assertSame(expected: 'bin', actual: $reader->extensionOf(mimeType: 'application/x-unknown'));
	}//end testTheReaderUsesTheMap()
}//end class
