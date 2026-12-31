<?php

/**
 * Direct tests for ObjectFileNameClash: the first free name in a folder for a desired file name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\ObjectFileNameClash;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFileNameClash::class)]
final class ObjectFileNameClashTest extends TestCase {

	/**
	 * A name nothing in the folder holds is kept as it is.
	 *
	 * @return void
	 */
	public function testAFreeNameIsKept(): void {
		$this->assertSame('report.pdf', (new ObjectFileNameClash())->freeName($this->folderWith([]), 'report.pdf'));
	}//end testAFreeNameIsKept()

	/**
	 * A taken name gets the first free counter before its extension.
	 *
	 * @return void
	 */
	public function testATakenNameGetsTheFirstFreeCounter(): void {
		$folder = $this->folderWith(['report.pdf', 'report (1).pdf', 'report (2).pdf']);

		$this->assertSame('report (3).pdf', (new ObjectFileNameClash())->freeName($folder, 'report.pdf'));
	}//end testATakenNameGetsTheFirstFreeCounter()

	/**
	 * Only the last dot starts the extension.
	 *
	 * @return void
	 */
	public function testOnlyTheLastDotStartsTheExtension(): void {
		$folder = $this->folderWith(['archive.tar.gz']);

		$this->assertSame('archive.tar (1).gz', (new ObjectFileNameClash())->freeName($folder, 'archive.tar.gz'));
	}//end testOnlyTheLastDotStartsTheExtension()

	/**
	 * A name without an extension, or one that starts with its only dot, gets the counter at the end.
	 *
	 * @return void
	 */
	public function testANameWithoutAnExtensionGetsTheCounterAtTheEnd(): void {
		$folder = $this->folderWith(['README', '.env']);
		$clash  = new ObjectFileNameClash();

		$this->assertSame('README (1)', $clash->freeName($folder, 'README'));
		$this->assertSame('.env (1)', $clash->freeName($folder, '.env'));
	}//end testANameWithoutAnExtensionGetsTheCounterAtTheEnd()

	/**
	 * When every counter up to 999 is taken, a random hex suffix takes its place.
	 *
	 * @return void
	 */
	public function testARandomSuffixWhenEveryCounterIsTaken(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(
			static fn (string $name): bool => preg_match('/^data( \(\d+\))?\.csv$/', $name) === 1
		);

		$name = (new ObjectFileNameClash())->freeName($folder, 'data.csv');

		$this->assertMatchesRegularExpression('/^data \([0-9a-f]{8}\)\.csv$/', $name);
	}//end testARandomSuffixWhenEveryCounterIsTaken()

	/**
	 * A folder holding exactly the given names.
	 *
	 * @param array<int, string> $names The names already in the folder.
	 *
	 * @return Folder
	 */
	private function folderWith(array $names): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(
			static fn (string $name): bool => in_array($name, $names, true)
		);

		return $folder;
	}//end folderWith()
}//end class
