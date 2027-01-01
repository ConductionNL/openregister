<?php

/**
 * Unit tests for OpenedFile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\ExtractionSource;
use OCA\OpenRegister\Files\Service\TextExtraction\OpenedFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An opened file stamps every text payload it is given with its own modification time.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\OpenedFile::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\SourceText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\ExtractionSource::class)]
class OpenedFileTest extends TestCase {

	private function file(int $timestamp): OpenedFile {
		$source = new ExtractionSource(sourceType: 'file', sourceId: 42, sourceMeta: ['mtime' => $timestamp], method: 'llphant');

		return new OpenedFile(source: $source, timestamp: $timestamp);
	}

	public function testItKeepsTheSourceAndTheTimestamp(): void {
		$file = $this->file(timestamp: 1700000000);

		$this->assertSame(42, $file->source->sourceId);
		$this->assertSame(1700000000, $file->timestamp);
	}

	public function testATextPayloadIsStampedWithTheFilesModificationTime(): void {
		$payload = ['source_type' => 'file', 'source_id' => 42, 'text' => 'hello'];

		$text = $this->file(timestamp: 1700000123)->text(payload: $payload);

		$this->assertSame($payload, $text->payload);
		$this->assertSame(1700000123, $text->sourceTimestamp);
		$this->assertSame(1700000123, $text->chunkSource()->sourceTimestamp);
	}
}//end class
