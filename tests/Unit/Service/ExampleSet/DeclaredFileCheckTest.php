<?php

/**
 * Unit tests for DeclaredFileCheck: a declared file's path stays inside the
 * fragment's folder and names a readable file, and its tags are a list of
 * non-empty names.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\DeclaredFileCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeclaredFileCheckTest extends TestCase {
	/**
	 * A scratch folder: fragment/ with a file and a sub folder, and a file beside fragment/.
	 *
	 * @var string
	 */
	private string $root = '';

	protected function setUp(): void {
		$this->root = sys_get_temp_dir().'/declared-file-check-'.bin2hex(random_bytes(4));
		mkdir($this->root.'/fragment/docs', 0777, true);
		file_put_contents($this->root.'/fragment/docs/nota.pdf', 'pdf');
		file_put_contents($this->root.'/outside.txt', 'secret');
	}//end setUp()

	protected function tearDown(): void {
		@unlink($this->root.'/fragment/docs/nota.pdf');
		@unlink($this->root.'/outside.txt');
		@rmdir($this->root.'/fragment/docs');
		@rmdir($this->root.'/fragment');
		@rmdir($this->root);
	}//end tearDown()

	public function testPathInsideTheFragmentIsItsRealPath(): void {
		$path = (new DeclaredFileCheck())->pathOf($this->root.'/fragment', 'docs/nota.pdf');

		$this->assertSame(realpath($this->root.'/fragment/docs/nota.pdf'), $path);
	}//end testPathInsideTheFragmentIsItsRealPath()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function refusedPaths(): array {
		return [
			'leaves the folder'  => ['../outside.txt'],
			'does not exist'     => ['docs/missing.pdf'],
			'is a folder'        => ['docs'],
			'is the folder only' => ['.'],
		];
	}//end refusedPaths()

	#[DataProvider('refusedPaths')]
	public function testPathOutsideOrNotAFileIsRefused(string $path): void {
		$this->assertNull((new DeclaredFileCheck())->pathOf($this->root.'/fragment', $path));
	}//end testPathOutsideOrNotAFileIsRefused()

	public function testMissingFragmentFolderRefusesEveryPath(): void {
		$this->assertNull((new DeclaredFileCheck())->pathOf($this->root.'/nowhere', 'docs/nota.pdf'));
	}//end testMissingFragmentFolderRefusesEveryPath()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<int, string>|null}>
	 */
	public static function tagCases(): array {
		return [
			'no tags'            => [['path' => 'a'], []],
			'list of names'      => [['tags' => ['nota', 'zaak']], ['nota', 'zaak']],
			'duplicates removed' => [['tags' => ['nota', 'zaak', 'nota']], ['nota', 'zaak']],
			'not a list'         => [['tags' => 'nota'], null],
			'a map'              => [['tags' => ['a' => 'nota']], null],
			'blank name'         => [['tags' => ['nota', '  ']], null],
			'non-string name'    => [['tags' => ['nota', 3]], null],
		];
	}//end tagCases()

	/**
	 * @param array<string, mixed>    $file     The declared file.
	 * @param array<int, string>|null $expected The tags, or null when refused.
	 *
	 * @return void
	 */
	#[DataProvider('tagCases')]
	public function testTagsAreAListOfNonEmptyNames(array $file, ?array $expected): void {
		$this->assertSame($expected, (new DeclaredFileCheck())->tagsOf($file));
	}//end testTagsAreAListOfNonEmptyNames()
}//end class
