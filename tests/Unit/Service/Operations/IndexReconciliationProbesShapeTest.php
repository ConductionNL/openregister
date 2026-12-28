<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The exact shape of IndexReconciliationProbes::probes(): the six slugs in
 * order, every key of every probe in order with its value, the skip reason of
 * the embedding probe with vectorisation off and on, and that each `query` is
 * a closure over the named query builder of that probe.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Closure;
use OCA\OpenRegister\Service\Operations\IndexReconciliationProbes;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;

class IndexReconciliationProbesShapeTest extends TestCase
{
    private function probes(mixed $stored, string $objectIndexComplete = '1'): array
    {
        $appConfig = $this->createStub(IAppConfig::class);
        $appConfig->method('getValueString')->willReturnCallback(
            fn (string $app, string $key): string => $key === 'object_index_complete' ? $objectIndexComplete : $stored
        );

        return (new IndexReconciliationProbes($appConfig))->probes();
    }

    private function withoutQueries(array $probes): array
    {
        $shape = [];
        foreach ($probes as $slug => $probe) {
            $this->assertInstanceOf(Closure::class, $probe['query']);
            $function = new ReflectionFunction($probe['query']);
            $probe['query'] = $function->getName();
            $shape[$slug] = $probe;
        }

        return $shape;
    }

    private function expected(?string $skip, ?string $objectIndexSkip = null): array
    {
        return [
            'index-file-missing' => [
                'title' => 'Files the index never read',
                'description' => 'A file in extraction scope with no chunks and no recorded skip.',
                'repair' => 'Queue a text extraction for each file.',
                'repairKind' => 'queue-file-extraction',
                'repairColumn' => 'fileid',
                'table' => 'filecache',
                'query' => 'missingFilesQuery',
            ],
            'index-chunk-orphaned' => [
                'title' => 'Chunks of a file that is gone',
                'description' => 'A chunk whose source file no longer exists.',
                'repair' => 'Delete the chunks.',
                'repairKind' => 'delete',
                'table' => 'openregister_chunks',
                'query' => 'orphanedChunksQuery',
            ],
            'index-object-chunk-orphaned' => [
                'title' => 'Chunks of an object that is gone',
                'description' => 'A chunk whose source object no longer exists.',
                'repair' => 'Delete the chunks.',
                'repairKind' => 'delete',
                'table' => 'openregister_chunks',
                'skip' => $objectIndexSkip,
                'query' => 'orphanedObjectChunksQuery',
            ],
            'index-chunk-stale' => [
                'title' => 'Chunks older than their file',
                'description' => 'A chunk written before its source file last changed.',
                'repair' => 'Queue a text extraction for each file.',
                'repairKind' => 'queue-file-extraction',
                'repairColumn' => 'source_id',
                'table' => 'openregister_chunks',
                'query' => 'staleChunksQuery',
            ],
            'index-embedding-missing' => [
                'title' => 'Chunks marked embedded without an embedding',
                'description' => 'A content chunk recorded as vectorised while no embedding exists for it, with vectorisation on.',
                'repair' => 'Mark the chunks for vectorisation again.',
                'repairKind' => 'mark-for-vectorisation',
                'table' => 'openregister_chunks',
                'skip' => $skip,
                'query' => 'missingEmbeddingsQuery',
            ],
            'index-embedding-orphaned' => [
                'title' => 'Embeddings of a chunk that is gone',
                'description' => 'An embedding of a file chunk that no longer exists.',
                'repair' => 'Delete the embeddings.',
                'repairKind' => 'delete',
                'table' => 'openregister_vectors',
                'query' => 'orphanedEmbeddingsQuery',
            ],
        ];
    }

    public function testWithVectorisationOffTheEmbeddingProbeSaysWhyItSkips(): void
    {
        $expected = $this->expected('Vectorisation is switched off, so missing embeddings are not checked.');

        $this->assertSame($expected, $this->withoutQueries($this->probes('')));
        $this->assertSame($expected, $this->withoutQueries($this->probes('{"vectorizationEnabled":"yes"}')));
    }

    public function testWithVectorisationOnNoProbeSkips(): void
    {
        $this->assertSame($this->expected(null), $this->withoutQueries($this->probes('{"vectorizationEnabled":true}')));
    }

    public function testWithAnIncompleteObjectIndexTheOrphanedObjectChunkProbeSaysWhyItSkips(): void
    {
        $expected = $this->expected(
            null,
            'The object index is not complete yet, so a missing object cannot be told from one the index has not read.'
        );

        $this->assertSame($expected, $this->withoutQueries($this->probes('{"vectorizationEnabled":true}', '0')));
        $this->assertSame($expected, $this->withoutQueries($this->probes('{"vectorizationEnabled":true}', '')));
    }
}
