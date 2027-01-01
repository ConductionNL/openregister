<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of the five IndexReconciliationProbes query builders, which
 * no test called by name: missing files (home storage files under files/,
 * not directories, not trash/appdata/versions/cache/thumbnails, not empty,
 * without a file chunk), orphaned chunks (file chunks whose file is gone),
 * stale chunks (written before the file's mtime, in the platform's own
 * datetime), missing embeddings (vectorised content chunks without a vector)
 * and orphaned embeddings (file vectors without a chunk).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Operations\IndexReconciliationProbes;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class IndexReconciliationQueriesDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function built(callable $query, string $provider=IDBConnection::PLATFORM_MYSQL): array
    {
        $this->queryLog = [];
        $qb = $this->recordingBuilder();
        $connection = $this->createStub(IDBConnection::class);
        $connection->method('getDatabaseProvider')->willReturn($provider);
        $qb->method('getConnection')->willReturn($connection);

        $this->assertSame($qb, $query($qb));
        return $this->queryLog;
    }

    private function has(array $log, string $needle): bool
    {
        foreach ($log as $line) {
            if (str_contains($line, $needle) === true) {
                return true;
            }
        }

        return false;
    }

    public function testMissingFilesQuery(): void
    {
        $log = $this->built(IndexReconciliationProbes::missingFilesQuery(...));

        $this->assertTrue($this->has($log, 'from(filecache, fc)'));
        $this->assertTrue($this->has($log, 'isNull(ch.id)'));
        $this->assertTrue($this->has($log, '= httpd/unix-directory'));
        $this->assertTrue($this->has($log, '= home::%'));
        foreach (['%files_trashbin%', 'appdata_%', '%files_versions%', '%cache%', '%thumbnails%'] as $excluded) {
            $this->assertTrue($this->has($log, '= ' . $excluded . ','), $excluded);
        }

        $this->assertSame(5, count(array_filter($log, static fn (string $line): bool => str_contains($line, 'expr.notLike(fc.path'))));
        $this->assertTrue($this->has($log, '= files/%'));
        $this->assertTrue($this->has($log, 'gt(fc.size'));
    }

    public function testOrphanedAndStaleChunkQueries(): void
    {
        $orphaned = $this->built(IndexReconciliationProbes::orphanedChunksQuery(...));
        $this->assertTrue($this->has($orphaned, 'leftJoin(ch, filecache, fc'));
        $this->assertTrue($this->has($orphaned, 'isNull(fc.fileid)'));
        $this->assertTrue($this->has($orphaned, 'eq(ch.source_type'));

        $stale = $this->built(IndexReconciliationProbes::staleChunksQuery(...), IDBConnection::PLATFORM_POSTGRES);
        $this->assertTrue($this->has($stale, 'innerJoin(ch, filecache, fc'));
        $this->assertTrue($this->has($stale, 'lt(ch.updated_at, TO_TIMESTAMP(fc.mtime)'));
    }

    public function testEmbeddingQueries(): void
    {
        $missing = $this->built(IndexReconciliationProbes::missingEmbeddingsQuery(...));
        $this->assertTrue($this->has($missing, 'gte(ch.chunk_index'));
        $this->assertTrue($this->has($missing, 'eq(ch.vectorized'));
        $this->assertTrue($this->has($missing, '= true, ' . IQueryBuilder::PARAM_BOOL));
        $this->assertTrue($this->has($missing, 'isNull(v.id)'));

        $orphaned = $this->built(IndexReconciliationProbes::orphanedEmbeddingsQuery(...));
        $this->assertTrue($this->has($orphaned, 'from(openregister_vectors, v)'));
        $this->assertTrue($this->has($orphaned, 'eq(v.entity_type, :'));
        $this->assertTrue($this->has($orphaned, 'isNull(ch.id)'));
    }
}
