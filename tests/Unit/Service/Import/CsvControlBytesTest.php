<?php

/**
 * CsvControlBytesTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Import\CsvControlBytes::cleanCopy}:
 * a CSV with C0 control bytes is copied without them (tab, line feed, carriage
 * return and UTF-8 text stay), a clean file is left alone (openregister#2725).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\CsvControlBytes;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CsvControlBytesTest extends TestCase {

	/** @var list<string> */
	private array $files = [];

	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}
	}

	private function csv(string $content): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'or-csv-test-');
		file_put_contents($path, $content);
		$this->files[] = $path;
		return $path;
	}

	public function testCleanFileNeedsNoCopy(): void {
		$path = $this->csv("name,note\r\nA,\"tab\there\"\nB,café ☕\n");

		$this->assertNull(CsvControlBytes::cleanCopy($path));
	}

	public function testControlBytesAreStrippedAndStructureKept(): void {
		$path = $this->csv("name,note\r\nA,hello\x01world\nB,bell\x07\x00here\x7F\nC,\"tab\there\" café\n");

		$clean = CsvControlBytes::cleanCopy($path);
		$this->assertNotNull($clean);
		$this->files[] = $clean['path'];

		$this->assertSame(4, $clean['removed']);
		$this->assertSame("name,note\r\nA,helloworld\nB,bellhere\nC,\"tab\there\" café\n", file_get_contents($clean['path']));
		$this->assertStringContainsString("\x01", (string) file_get_contents($path), 'the uploaded file itself is not changed');
	}

	public function testCleanedCopyReadsAsText(): void {
		$path  = $this->csv("name,note\nA,hello\x01world\n");
		$finfo = new \finfo(FILEINFO_MIME_TYPE);
		$this->assertSame('application/octet-stream', $finfo->file($path), 'precondition: the reader sees a binary file');

		$clean = CsvControlBytes::cleanCopy($path);
		$this->assertNotNull($clean);
		$this->files[] = $clean['path'];

		$this->assertStringStartsWith('text/', (string) $finfo->file($clean['path']));
	}

	public function testControlByteAfterTheFirstChunkIsFound(): void {
		$path = $this->csv("name,note\n" . str_repeat("A,plain\n", 200000) . "B,late\x02byte\n");

		$clean = CsvControlBytes::cleanCopy($path);
		$this->assertNotNull($clean);
		$this->files[] = $clean['path'];

		$this->assertSame(1, $clean['removed']);
		$this->assertStringEndsWith("B,latebyte\n", (string) file_get_contents($clean['path']));
	}

	public function testAFileThatCannotBeOpenedNeedsNoCopy(): void {
		$path = $this->csv("name\nA,hello\x01world\n");
		FunctionShadow::override(
			'fopen',
			static fn (array $args, callable $real): mixed => $args[0] === $path ? false : $real(...$args)
		);

		$this->assertNull(CsvControlBytes::cleanCopy($path));
	}

	public function testWithoutATemporaryFileTheCopyIsRefused(): void {
		$path = $this->csv("name\nA,hello\x01world\n");
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): bool => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not prepare the CSV file for import');
		CsvControlBytes::cleanCopy($path);
	}
}
