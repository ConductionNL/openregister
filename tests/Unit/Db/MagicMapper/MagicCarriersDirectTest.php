<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Db helper methods no test called:
 * MagicColumnNameClaims::claim (a sanitised name that collides gets the
 * first free _N suffix and a warning), MagicTableDdl::quoted (double quotes
 * on PostgreSQL, backticks elsewhere), MagicTableTarget::logContext,
 * SchemaRequestMemo::forgetLoads (loads forgotten, update events kept),
 * SearchLeafScope::hasColumn, SearchLeaf::similarity,
 * MagicUnprocessedUploads::without and MagicFacetFieldLabel::labelOf.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameClaims;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetFieldLabel;
use OCA\OpenRegister\Db\MagicMapper\MagicTableDdl;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\MagicMapper\MagicUnprocessedUploads;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class MagicCarriersDirectTest extends TestCase
{
    public function testClaimKeepsAFreeNameAndSuffixesACollision(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('warning')->with(
            $this->anything(),
            $this->callback(static fn (array $context): bool => $context['collidingColumn'] === 'title')
        );
        $claims = new MagicColumnNameClaims([['name' => 'title'], ['name' => 'title_1']], $logger);

        $this->assertSame('summary', $claims->claim('summary', 'summary'));
        $this->assertSame('title_2', $claims->claim('Title', 'title'));
        $this->assertSame('title_3', $claims->claim('TITLE', 'title'));
    }

    public function testQuotedFollowsThePlatform(): void
    {
        $postgres = new MagicTableDdl(new PostgreSQLPlatform(), 'oc_t');
        $maria    = new MagicTableDdl(new MariaDBPlatform(), 'oc_t');

        $this->assertSame('"naam"', $postgres->quoted('naam'));
        $this->assertSame('`naam`', $maria->quoted('naam'));
        $this->assertTrue($postgres->isPostgres);
        $this->assertTrue($maria->isMariaDb);
    }

    public function testLogContextNamesRegisterSchemaAndTable(): void
    {
        $register = new Register();
        $register->setId(4);
        $schema = new Schema();
        $schema->setId(9);
        $target = new MagicTableTarget($register, $schema);
        $target->tableName = 'oc_openregister_table_4_9';

        $this->assertSame(
            ['file' => 'X.php', 'line' => 12, 'registerId' => 4, 'schemaId' => 9, 'tableName' => 'oc_openregister_table_4_9'],
            $target->logContext('X.php', 12)
        );
    }

    public function testForgetLoadsKeepsUpdateEvents(): void
    {
        $memo = new SchemaRequestMemo();
        $memo->refs         = ['a' => 1];
        $memo->scoped       = ['b' => 2];
        $memo->updateEvents = ['c' => 3];

        $memo->forgetLoads();

        $this->assertSame([], $memo->refs);
        $this->assertSame([], $memo->scoped);
        $this->assertSame(['c' => 3], $memo->updateEvents);
    }

    public function testHasColumnIsOpenUntilColumnsAreKnown(): void
    {
        $scope = new SearchLeafScope(new Schema(), true);
        $this->assertTrue($scope->hasColumn('anything'));

        $scope->existingColumns = ['naam'];
        $this->assertTrue($scope->hasColumn('naam'));
        $this->assertFalse($scope->hasColumn('Naam'));
    }

    public function testSimilarityQuotesTheLiteralAndGuardsNulls(): void
    {
        $scope = new SearchLeafScope(new Schema(), true);
        $scope->connection = new class {
            public function quote(string $value): string
            {
                return "'" . str_replace("'", "''", $value) . "'";
            }
        };

        $this->assertSame("similarity(t.naam, 'o''brien') > 0.1", $scope->term('%o\'brien%', "o'brien")->similarity('t.naam', 't.naam::text'));
        $this->assertSame(
            "similarity(COALESCE(t.naam::text, ''), 'jan') > 0.1",
            $scope->nullSafeTerm('%jan%', 'jan')->similarity('t.naam', 't.naam::text')
        );
    }

    public function testWithoutDropsDataUrlsOnly(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(3))->method('warning');
        $uploads = new MagicUnprocessedUploads($logger);
        $file    = ['name' => 'bijlage', 'config' => ['type' => 'file']];
        $files   = ['name' => 'bijlagen', 'config' => ['type' => 'array', 'items' => ['type' => 'file']]];

        $this->assertNull($uploads->without($file, 'data:text/plain;base64,aGk='));
        $this->assertSame('https://x/f.pdf', $uploads->without($file, 'https://x/f.pdf'));
        $this->assertSame([12], $uploads->without($files, ['data:a;base64,', 12]));
        $this->assertNull($uploads->without($files, ['data:b;base64,']));
        $this->assertSame(['data:c'], $uploads->without(['name' => 'tags', 'config' => ['type' => 'array']], ['data:c']));
        $this->assertSame('data:d', $uploads->without(['name' => 'naam', 'config' => []], 'data:d'));
    }

    public function testLabelOfFallsBackWhenNothingResolves(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willThrowException(new RuntimeException('no table'));
        $uuid  = '0b8d6c1e-2f4a-4c3b-9d5e-6f7a8b9c0d1e';
        $names = $this->createMock(ObjectNameCacheInterface::class);
        $names->method('getMultipleObjectNames')->willReturn([$uuid => 'Dossier Hendriks']);

        $bare = new MagicFacetFieldLabel($db, null);
        $this->assertSame('Register 5', $bare->labelOf('_register', 5));
        $this->assertSame('Schema 7', $bare->labelOf('_schema', '7'));
        $this->assertSame('abc', $bare->labelOf('_register', 'abc'));
        $this->assertSame('0b8d6c1e...', $bare->labelOf('zaak', $uuid));
        $this->assertSame('org-1...', $bare->labelOf('_organisation', 'org-1'));
        $this->assertSame('', $bare->labelOf('_organisation', ''));
        $this->assertSame('3', $bare->labelOf('aantal', 3));

        $named = new MagicFacetFieldLabel($db, $names);
        $this->assertSame('Dossier Hendriks', $named->labelOf('zaak', $uuid));
    }
}
