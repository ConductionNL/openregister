<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the text extraction carriers no test named:
 * EntityExtractionRun (each recorded chunk adds its counts to the totals),
 * the read runs start empty (BlockReadRun, InlineReadRun), the value
 * carriers keep what they are given, and ObjectHandler implements
 * TextExtractionHandlerInterface.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use OCA\OpenRegister\Files\Service\TextExtraction\BlockReadRun;
use OCA\OpenRegister\Files\Service\TextExtraction\DocumentPart;
use OCA\OpenRegister\Files\Service\TextExtraction\DocumentRead;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityExtractionRequest;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityExtractionRun;
use OCA\OpenRegister\Files\Service\TextExtraction\InlineReadRun;
use OCA\OpenRegister\Files\Service\TextExtraction\ObjectHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\RelatedPartLookup;
use OCA\OpenRegister\Files\Service\TextExtraction\TableContent;
use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionHandlerInterface;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

class TextExtractionCarriersTest extends TestCase
{
    public function testEntityExtractionRunAddsEachChunkToItsTotals(): void
    {
        $request = new EntityExtractionRequest('file', 7);
        $run     = new EntityExtractionRun($request);

        self::assertSame(['chunks_processed' => 0, 'entities_found' => 0, 'relations_created' => 0], $run->totals());
        self::assertNull($run->chunk);

        $run->record(['entities_found' => 3, 'relations_created' => 1]);
        $run->record(['entities_found' => 2, 'relations_created' => 0]);

        self::assertSame(['chunks_processed' => 2, 'entities_found' => 5, 'relations_created' => 1], $run->totals());
        self::assertSame($request, $run->request);
    }

    public function testEntityExtractionRequestOptionsDefaultToNone(): void
    {
        $request = new EntityExtractionRequest('object', 12);
        self::assertSame(['object', 12, []], [$request->sourceType, $request->sourceId, $request->options]);

        self::assertSame(['force' => true], (new EntityExtractionRequest('file', 1, ['force' => true]))->options);
    }

    public function testReadRunsStartEmpty(): void
    {
        $block = new BlockReadRun(['rId1' => 'media/a.png'], 2);
        self::assertSame([], $block->images);
        self::assertSame(['rId1' => 'media/a.png'], $block->relationships);
        self::assertSame(2, $block->depth);

        $inline = new InlineReadRun(['rId2' => 'media/b.png']);
        self::assertSame(['text' => '', 'images' => [], 'textBoxes' => []], $inline->inline);
        self::assertSame(['name' => '', 'description' => ''], $inline->picture);
        self::assertSame(['rId2' => 'media/b.png'], $inline->relationships);
    }

    public function testValueCarriersKeepWhatTheyAreGiven(): void
    {
        $document = new DOMDocument();
        $part     = new DocumentPart($document, null, null, ['rId1' => 'x']);
        self::assertSame([$document, null, null, ['rId1' => 'x']], [$part->document, $part->styles, $part->numbering, $part->relationships]);

        $file = $this->createMock(File::class);
        $read = new DocumentRead($file, 'application/pdf');
        self::assertSame([$file, 'application/pdf'], [$read->file, $read->mimeType]);

        $lookup = new RelatedPartLookup(['rId3' => 'styles.xml'], '/styles', 'word/styles.xml');
        self::assertSame([['rId3' => 'styles.xml'], '/styles', 'word/styles.xml'], [$lookup->relationships, $lookup->typeSuffix, $lookup->fallback]);

        $table = new TableContent([['a', 'b']], ['img']);
        self::assertSame([[['a', 'b']], ['img']], [$table->rows, $table->images]);
    }

    public function testTheObjectHandlerIsATextExtractionHandler(): void
    {
        self::assertTrue(is_subclass_of(ObjectHandler::class, TextExtractionHandlerInterface::class));
    }
}//end class
