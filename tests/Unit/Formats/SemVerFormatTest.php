<?php

/**
 * The `semver` string format: what Semantic Versioning 2.0.0 accepts and
 * refuses
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\SemVerFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The format tested on its own rather than only through the OAS documents
 * that declare it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class SemVerFormatTest extends TestCase {

	/**
	 * Versions the specification accepts.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function validVersions(): array {
		return [
			'plain'                   => ['1.2.3'],
			'all zero'                => ['0.0.0'],
			'large numbers'           => ['10.200.3000'],
			'pre-release'             => ['1.0.0-alpha'],
			'dotted pre-release'      => ['1.0.0-alpha.1'],
			'numeric pre-release'     => ['1.0.0-0.3.7'],
			'hyphen in pre-release'   => ['1.0.0-x-y-z.--'],
			'leading zero alphanum'   => ['1.0.0-0abc'],
			'build metadata'          => ['1.0.0+20130313144700'],
			'pre-release and build'   => ['1.0.0-beta+exp.sha.5114f85'],
			'build with leading zero' => ['1.0.0+001'],
		];
	}//end validVersions()

	/**
	 * Each is accepted.
	 *
	 * @param string $version The version.
	 *
	 * @return void
	 */
	#[DataProvider('validVersions')]
	public function testAValidVersionIsAccepted(string $version): void {
		$this->assertTrue((new SemVerFormat())->validate($version));
	}//end testAValidVersionIsAccepted()

	/**
	 * Versions the specification refuses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function invalidVersions(): array {
		return [
			'empty'                     => [''],
			'two parts'                 => ['1.2'],
			'four parts'                => ['1.2.3.4'],
			'leading v'                 => ['v1.2.3'],
			'leading zero major'        => ['01.2.3'],
			'leading zero minor'        => ['1.02.3'],
			'leading zero patch'        => ['1.2.03'],
			'leading zero pre-release'  => ['1.0.0-01'],
			'empty pre-release'         => ['1.0.0-'],
			'empty pre-release part'    => ['1.0.0-alpha..1'],
			'empty build'               => ['1.0.0+'],
			'invalid character'         => ['1.0.0-alpha_1'],
			'surrounding whitespace'    => [' 1.2.3'],
			'trailing newline'          => ["1.2.3\n"],
			'negative number'           => ['-1.2.3'],
			'letters only'              => ['abc'],
		];
	}//end invalidVersions()

	/**
	 * Each is refused.
	 *
	 * @param string $version The version.
	 *
	 * @return void
	 */
	#[DataProvider('invalidVersions')]
	public function testAnInvalidVersionIsRefused(string $version): void {
		$this->assertFalse((new SemVerFormat())->validate($version));
	}//end testAnInvalidVersionIsRefused()

	/**
	 * Anything that is not a string is refused rather than cast.
	 *
	 * @return void
	 */
	public function testANonStringIsRefused(): void {
		$format = new SemVerFormat();

		$this->assertFalse($format->validate(123));
		$this->assertFalse($format->validate(1.2));
		$this->assertFalse($format->validate(null));
		$this->assertFalse($format->validate(['1.2.3']));
	}//end testANonStringIsRefused()
}//end class
