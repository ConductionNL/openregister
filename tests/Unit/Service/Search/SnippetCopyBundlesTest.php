<?php

/**
 * The two bundles ContentSnippetFinder takes hand over the services they were built with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;
use OCA\OpenRegister\Service\Search\SnippetCopyRecords;
use OCA\OpenRegister\Service\Search\SnippetCopyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SnippetCopyRecords::class)]
#[CoversClass(SnippetCopyText::class)]
final class SnippetCopyBundlesTest extends TestCase {
	public function testTheRecordsBundleHandsOverItsFilesAndVerdicts(): void {
		$files    = $this->createMock(ObjectFileRecordsInterface::class);
		$verdicts = $this->createMock(RedactionVerdictReaderInterface::class);

		$records = new SnippetCopyRecords(files: $files, verdicts: $verdicts);

		$this->assertSame($files, $records->files);
		$this->assertSame($verdicts, $records->verdicts);
	}

	public function testTheTextBundleHandsOverItsChunksAndRestrictions(): void {
		$chunks       = $this->createMock(ChunkMapperInterface::class);
		$restrictions = $this->createMock(FileReadRestrictionInterface::class);

		$text = new SnippetCopyText(chunks: $chunks, restrictions: $restrictions);

		$this->assertSame($chunks, $text->chunks);
		$this->assertSame($restrictions, $text->restrictions);
	}
}
