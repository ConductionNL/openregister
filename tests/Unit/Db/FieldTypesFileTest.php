<?php

/**
 * Tests for FieldTypesFile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\FieldTypesFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

#[CoversClass(\OCA\OpenRegister\Db\FieldTypesFile::class)]
final class FieldTypesFileTest extends TestCase {

	/**
	 * Temporary files written by a test.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
	}//end tearDown()

	/**
	 * Write a temporary file with the given content.
	 *
	 * @param string $content The file's content.
	 *
	 * @return string The path.
	 */
	private function file(string $content): string {
		$path = tempnam(sys_get_temp_dir(), 'field-types-');
		file_put_contents($path, $content);
		$this->files[] = $path;

		return $path;
	}//end file()

	/**
	 * A map comes back in the file's order, because the entity registers its columns in that order.
	 *
	 * @return void
	 */
	public function testTheMapKeepsTheFileOrder(): void {
		$path = $this->file('{"uuid": "string", "created": "datetime", "active": "boolean"}');

		$this->assertSame(['uuid' => 'string', 'created' => 'datetime', 'active' => 'boolean'], FieldTypesFile::read(path: $path));
	}//end testTheMapKeepsTheFileOrder()

	/**
	 * The file is read once: a change on disk after the first read is not seen.
	 *
	 * @return void
	 */
	public function testTheFileIsReadOncePerProcess(): void {
		$path = $this->file('{"uuid": "string"}');
		FieldTypesFile::read(path: $path);
		file_put_contents($path, '{"uuid": "integer"}');

		$this->assertSame(['uuid' => 'string'], FieldTypesFile::read(path: $path));
	}//end testTheFileIsReadOncePerProcess()

	/**
	 * A missing file is refused, not read as an entity without columns.
	 *
	 * @return void
	 */
	public function testAMissingFileIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);

		FieldTypesFile::read(path: sys_get_temp_dir() . '/no-such-field-types-' . uniqid() . '.json');
	}//end testAMissingFileIsRefused()

	/**
	 * A file that is not a JSON object of names is refused.
	 *
	 * @return void
	 */
	public function testAListIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);

		FieldTypesFile::read(path: $this->file('["string", "json"]'));
	}//end testAListIsRefused()

	/**
	 * Broken JSON is refused.
	 *
	 * @return void
	 */
	public function testBrokenJsonIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);

		FieldTypesFile::read(path: $this->file('{"uuid": '));
	}//end testBrokenJsonIsRefused()

	/**
	 * A field mapped to anything but a type name is refused.
	 *
	 * @return void
	 */
	public function testANonStringTypeIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);

		FieldTypesFile::read(path: $this->file('{"uuid": {"type": "string"}}'));
	}//end testANonStringTypeIsRefused()
}//end class
