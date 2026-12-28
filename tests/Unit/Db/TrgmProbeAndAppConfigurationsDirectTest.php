<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of MagicSearchHandler::hasPgTrgmExtension and
 * ConfigurationMapper::findByAppAcrossOrganisations, which no test called:
 * the pg_trgm answer is false off PostgreSQL without a query, read once per
 * handler on PostgreSQL, and false with a warning when the probe fails; an
 * app's configurations are read newest first and paged, with no organisation
 * condition.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

class TrgmProbeAndAppConfigurationsDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function search(IDBConnection $db, LoggerInterface $logger): MagicSearchHandler
    {
        return new MagicSearchHandler(
        	core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
        		db: $db,
        		logger: $logger,
        		schemaTypeConverter: new SchemaTypeConverter(),
        		dateTimeNormalizer: new DateTimeNormalizer(new NullLogger())
        	),
        	access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
        		rbacHandler: $this->createStub(MagicRbacHandler::class),
        		organizationHandler: $this->createStub(MagicOrganizationHandler::class),
        		relatedRows: $this->createStub(RelatedRowQueryApplier::class)
        	),
        	columns: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns(
        		searchProfile: new PropertySearchProfile()
        	)
        );
    }

    public function testNoProbeOffPostgres(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
        $db->expects($this->never())->method('prepare');

        $this->assertFalse($this->search($db, new NullLogger())->hasPgTrgmExtension());
    }

    public function testPostgresIsProbedOncePerHandler(): void
    {
        $result = $this->createStub(IResult::class);
        $result->method('fetchOne')->willReturn('1');
        $statement = $this->createStub(IPreparedStatement::class);
        $statement->method('execute')->willReturn($result);
        $db = $this->createMock(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $db->expects($this->once())->method('prepare')->with($this->stringContains("extname = 'pg_trgm'"))->willReturn($statement);
        $handler = $this->search($db, new NullLogger());

        $this->assertTrue($handler->hasPgTrgmExtension());
        $this->assertTrue($handler->hasPgTrgmExtension());
    }

    public function testPostgresWithoutTheExtensionAnswersFalse(): void
    {
        $result = $this->createStub(IResult::class);
        $result->method('fetchOne')->willReturn('0');
        $statement = $this->createStub(IPreparedStatement::class);
        $statement->method('execute')->willReturn($result);
        $db = $this->createStub(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $db->method('prepare')->willReturn($statement);

        $this->assertFalse($this->search($db, new NullLogger())->hasPgTrgmExtension());
    }

    public function testAFailedProbeAnswersFalseWithAWarning(): void
    {
        $db = $this->createStub(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $db->method('prepare')->willThrowException(new RuntimeException('no catalog'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('pg_trgm'), ['error' => 'no catalog']);

        $this->assertFalse($this->search($db, $logger)->hasPgTrgmExtension());
    }

    public function testFindByAppAcrossOrganisationsHasNoOrganisationCondition(): void
    {
        $this->queryLog   = [];
        $this->queuedRows = [[['id' => 5, 'app' => 'dossiq']]];
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        $mapper = new ConfigurationMapper(
            $db,
            new MapperTenancy(
                $db,
                $this->createStub(OrganisationMapperInterface::class),
                $this->createStub(IUserSession::class),
                $this->createStub(IGroupManager::class)
            ),
            $this->createStub(IUserSession::class),
            $this->createStub(EntityEventsInterface::class)
        );

        $found = $mapper->findByAppAcrossOrganisations('dossiq', new ListQuery(limit: 15, offset: 30));

        $this->assertSame(5, $found[0]->getId());
        $this->assertContains('#1 expr.eq(app, :p1, NULL)', $this->queryLog);
        $this->assertContains('#1 setMaxResults(15)', $this->queryLog);
        $this->assertContains('#1 setFirstResult(30)', $this->queryLog);
        $this->assertContains('#1 orderBy(created, DESC)', $this->queryLog);
        foreach ($this->queryLog as $line) {
            $this->assertStringNotContainsString('organisation', $line);
        }
    }
}
