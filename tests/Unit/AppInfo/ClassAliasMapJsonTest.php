<?php

/**
 * ClassAliasMapJsonTest: a JSON class alias map file is read into entries with defaulted flags.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use OCA\OpenRegister\AppInfo\ClassAliasMapJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The entries of one JSON map file.
 */
#[CoversClass(ClassAliasMapJson::class)]
final class ClassAliasMapJsonTest extends TestCase {

	/**
	 * Files written by a test, removed afterwards.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}

	private function mapFile(string $json): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'alias-map-');
		file_put_contents($path, $json);
		$this->files[] = $path;
		return $path;
	}

	public function testEachEntryGetsItsFlagsWithLazyAndServiceAsDefaults(): void {
		$path = $this->mapFile(
			(string) json_encode(
				[
					'aliases' => [
						'Old\\Plain'   => ['class' => 'New\\Plain'],
						'Old\\Eager'   => ['class' => 'New\\Eager', 'eager' => true, 'service' => false],
						'Old\\Strings' => ['class' => 'New\\Strings', 'eager' => 'yes', 'service' => 'no'],
					],
				]
			)
		);

		$this->assertSame(
			[
				'Old\\Plain'   => ['class' => 'New\\Plain', 'eager' => false, 'service' => true],
				'Old\\Eager'   => ['class' => 'New\\Eager', 'eager' => true, 'service' => false],
				'Old\\Strings' => ['class' => 'New\\Strings', 'eager' => false, 'service' => false],
			],
			(new ClassAliasMapJson(path: $path))->entries()
		);
	}

	public function testAMissingFileIsAnEmptyMap(): void {
		$this->assertSame([], (new ClassAliasMapJson(path: sys_get_temp_dir() . '/no-such-alias-map.json'))->entries());
	}

	public function testAFileWithoutAnAliasesObjectThrowsNamingTheFile(): void {
		$path = $this->mapFile('{"entries": {}}');

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('no "aliases" object: ' . $path);
		(new ClassAliasMapJson(path: $path))->entries();
	}

	public function testAnEntryWithoutAClassThrowsNamingTheOldName(): void {
		$path = $this->mapFile('{"aliases": {"Old\\\\Broken": {"eager": true}}}');

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('entry for Old\\Broken names no class');
		(new ClassAliasMapJson(path: $path))->entries();
	}
}//end class
