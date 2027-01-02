<?php

/**
 * SeedVocabularyRegister: reading a vocabulary fixture file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the repair step's fixture reading (plumbing).
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\SeedVocabularyRegister;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A missing or broken fixture is warned about and skipped; a valid one is read.
 */
class SeedVocabularyFixtureJsonLdTest extends TestCase {

	/**
	 * A missing file is null with a "not found" warning.
	 *
	 * @return void
	 */
	public function testAMissingFixtureIsWarnedAboutAndSkipped(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('not found'));

		$this->assertNull($this->read(path: sys_get_temp_dir() . '/no-such-tooi-fixture.jsonld', output: $output));
	}

	/**
	 * A file that is not JSON is null with a "not valid JSON" warning; a JSON object is returned as an array.
	 *
	 * @return void
	 */
	public function testABrokenFixtureIsSkippedAndAValidOneRead(): void {
		$file = tempnam(sys_get_temp_dir(), 'tooi');
		file_put_contents($file, '{not json');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('not valid JSON'));
		$this->assertNull($this->read(path: $file, output: $output));

		file_put_contents($file, '{"@graph": []}');
		$this->assertSame(['@graph' => []], $this->read(path: $file, output: $this->createMock(IOutput::class)));
		unlink($file);
	}

	/**
	 * Call the private static reader.
	 *
	 * @param string  $path   The fixture file.
	 * @param IOutput $output The repair output.
	 *
	 * @return array|null
	 */
	private function read(string $path, IOutput $output): ?array {
		return (new ReflectionMethod(SeedVocabularyRegister::class, 'fixtureJsonLd'))->invoke(null, $path, $output);
	}
}
