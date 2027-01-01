<?php

/**
 * SeedDirectoryImporter: the version a seed file declares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\SeedDirectoryImporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\SeedDirectoryImporter::class)]
class SeedDirectoryImporterVersionTest extends TestCase {

	/**
	 * Seed file contents and the version they declare.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function versions(): array {
		return [
			'top-level version'      => [['version' => '2.1.0', 'info' => ['version' => '9.9.9']], '2.1.0'],
			'info version'           => [['info' => ['version' => '3.0.0']], '3.0.0'],
			'numeric version'        => [['version' => 4], '4'],
			'no version'             => [[], '1.0.0'],
			'empty version'          => [['version' => ''], '1.0.0'],
			'version that is a list' => [['version' => ['1', '2']], '1.0.0'],
		];
	}//end versions()

	/**
	 * The declared version, else 1.0.0 for anything that is not a usable value.
	 *
	 * @param array<string, mixed> $data     The file's content.
	 * @param string               $expected The version.
	 *
	 * @return void
	 */
	#[DataProvider('versions')]
	public function testTheDeclaredVersion(array $data, string $expected): void {
		$importer = (new ReflectionClass(SeedDirectoryImporter::class))->newInstanceWithoutConstructor();

		$this->assertSame($expected, (new ReflectionMethod(SeedDirectoryImporter::class, 'version'))->invoke($importer, $data));
	}//end testTheDeclaredVersion()
}//end class
