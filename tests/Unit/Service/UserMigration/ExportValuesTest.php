<?php

/**
 * The user-migration export helpers: a list read from an import source, and a scalar reference.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-user-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Service\UserMigration\ExportValues;
use OCP\UserMigration\IImportSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExportValuesTest extends TestCase {

	/**
	 * Reads a list from a source holding the given file, or none.
	 *
	 * @param string|null $contents The file contents, or null when the file does not exist.
	 *
	 * @return array<int, array<mixed>>
	 */
	private function listFrom(?string $contents): array {
		$source = $this->createMock(IImportSource::class);
		$source->method('pathExists')->with('data.json')->willReturn($contents !== null);
		$source->method('getFileContents')->willReturn($contents ?? '');

		return (new class() {

			use ExportValues;

			/**
			 * @return array<int, array<mixed>>
			 */
			public function read(IImportSource $source, string $path): array {
				return self::listIn($source, $path);
			}
		})->read($source, 'data.json');
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function references(): array {
		return [
			'string'  => ['abc', 'abc'],
			'integer' => [42, '42'],
			'float'   => [1.5, '1.5'],
			'true'    => [true, '1'],
			'false'   => [false, ''],
			'null'    => [null, ''],
			'array'   => [['x'], ''],
		];
	}

	#[DataProvider('references')]
	public function testReferenceIsTheScalarAsStringOrEmpty(mixed $value, string $expected): void {
		$reader = new class() {

			use ExportValues;

			public function of(mixed $value): string {
				return self::reference($value);
			}
		};

		$this->assertSame($expected, $reader->of($value));
	}

	public function testAMissingFileIsAnEmptyList(): void {
		$this->assertSame([], $this->listFrom(null));
	}

	public function testInvalidJsonOrAScalarIsAnEmptyList(): void {
		$this->assertSame([], $this->listFrom('{not json'));
		$this->assertSame([], $this->listFrom('"text"'));
		$this->assertSame([], $this->listFrom('12'));
	}

	public function testOnlyArrayEntriesAreKeptAndReindexed(): void {
		$list = $this->listFrom('[1, {"id": "a"}, "x", null, ["b"], {"id": "c"}]');

		$this->assertSame([['id' => 'a'], ['b'], ['id' => 'c']], $list);
	}
}
