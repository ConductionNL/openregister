<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two reads the personal-state export classes share: the list a JSON file
 * of the export holds, and a register or schema reference as a string.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\UserMigration\ExportValues;
use OCP\UserMigration\IImportSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExportValues::class)]
final class ExportValuesTest extends TestCase {

	/**
	 * A class that uses the trait and exposes its two private static reads.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class() {
			use ExportValues;

			public function list(IImportSource $source, string $path): array {
				return self::listIn($source, $path);
			}

			public function ref(mixed $value): string {
				return self::reference($value);
			}
		};
	}

	/**
	 * An export that holds `$contents` at `$path`, or no file when `$contents` is null.
	 *
	 * @param string      $path     The file's path.
	 * @param string|null $contents The file's contents.
	 *
	 * @return IImportSource
	 */
	private function export(string $path, ?string $contents): IImportSource {
		$source = $this->createMock(IImportSource::class);
		$source->method('pathExists')->willReturnCallback(static fn (string $asked): bool => ($contents !== null && $asked === $path));
		$source->method('getFileContents')->willReturnCallback(static fn (string $asked): string => (string)$contents);

		return $source;
	}

	public function testAnAbsentFileHoldsNoList(): void {
		$this->assertSame([], $this->host()->list($this->export('a.json', null), 'a.json'));
		$this->assertSame([], $this->host()->list($this->export('other.json', '[{"id":1}]'), 'a.json'));
	}

	public function testAFileThatIsNotJsonOrNotAListHoldsNoList(): void {
		$this->assertSame([], $this->host()->list($this->export('a.json', 'not json'), 'a.json'));
		$this->assertSame([], $this->host()->list($this->export('a.json', '"text"'), 'a.json'));
		$this->assertSame([], $this->host()->list($this->export('a.json', '7'), 'a.json'));
		$this->assertSame([], $this->host()->list($this->export('a.json', ''), 'a.json'));
	}

	public function testAListKeepsItsObjectsInOrderAndDropsEntriesThatAreNotObjects(): void {
		$contents = '[{"register":"r1"},"stray",7,null,{"register":"r2","schema":"s"},[1,2]]';

		$this->assertSame(
			[['register' => 'r1'], ['register' => 'r2', 'schema' => 's'], [1, 2]],
			$this->host()->list($this->export('a.json', $contents), 'a.json')
		);
	}

	public function testAKeyedObjectIsReadAsItsValuesWithTheKeysDropped(): void {
		$this->assertSame(
			[['id' => 1], ['id' => 2]],
			$this->host()->list($this->export('a.json', '{"x":{"id":1},"y":{"id":2}}'), 'a.json')
		);
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function references(): array {
		return [
			'a string'   => ['registers', 'registers'],
			'an integer' => [12, '12'],
			'a float'    => [1.5, '1.5'],
			'true'       => [true, '1'],
			'false'      => [false, ''],
			'null'       => [null, ''],
			'an array'   => [['a'], ''],
			'an object'  => [new \stdClass(), ''],
		];
	}

	#[DataProvider('references')]
	public function testAReferenceIsAScalarAsAStringAndNothingElse(mixed $value, string $expected): void {
		$this->assertSame($expected, $this->host()->ref($value));
	}
}
