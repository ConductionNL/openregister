<?php

/**
 * DestructionCopyWriter: an empty copy, a list directory the location refuses, and a list id with no usable characters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\DestructionCopyTarget;
use OCA\OpenRegister\Service\Archival\DestructionCopyWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Archival\DestructionCopyWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionCopyTarget::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DestructionCopyWriterRefusalsTest extends TestCase {

	/**
	 * The scratch location.
	 *
	 * @var string
	 */
	private string $location = '';

	/**
	 * A fresh, writable location.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->location = sys_get_temp_dir().'/or-copy-'.bin2hex(random_bytes(4));
		mkdir($this->location);
	}//end setUp()

	/**
	 * Remove the location.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ((array) glob($this->location.'/*') as $entry) {
			@unlink((string) $entry);
		}

		@rmdir($this->location);
	}//end tearDown()

	/**
	 * Call a private unit on a writer built without collaborators.
	 *
	 * @param string            $method    The unit.
	 * @param array<int, mixed> $arguments Its arguments.
	 *
	 * @return mixed The result.
	 */
	private static function call(string $method, array $arguments): mixed {
		$writer = (new ReflectionClass(DestructionCopyWriter::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(DestructionCopyWriter::class, $method))->invokeArgs($writer, $arguments);
	}//end call()

	/**
	 * An empty copy is never written: it is refused, naming the object and the location.
	 *
	 * @return void
	 */
	public function testAnEmptyCopyIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The copy of object u-1 could not be written to the destruction copy location "/copies".');

		self::call('put', [new DestructionCopyTarget(path: $this->location.'/u-1.json', location: '/copies', uuid: 'u-1'), '']);
	}//end testAnEmptyCopyIsRefused()

	/**
	 * A file where the list directory should go is refused.
	 *
	 * @return void
	 */
	public function testAFileInPlaceOfTheListDirectoryIsRefused(): void {
		file_put_contents($this->location.'/list-1', 'in the way');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('refused a directory for list list-1');

		self::call('listDirectory', [$this->location, 'list-1']);
	}//end testAFileInPlaceOfTheListDirectoryIsRefused()

	/**
	 * A list id of only unusable characters is named "unnamed".
	 *
	 * @return void
	 */
	public function testAListIdOfOnlyUnusableCharactersIsUnnamed(): void {
		$this->assertSame('unnamed', self::call('safeName', ['../..']));
		$this->assertSame('list_1', self::call('safeName', ['list/1']));
	}//end testAListIdOfOnlyUnusableCharactersIsUnnamed()
}//end class
