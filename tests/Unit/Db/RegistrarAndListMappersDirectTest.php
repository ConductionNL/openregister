<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of three lib/Db methods no test called: DbRegistrar::bind
 * (each contract registered as an alias of its class), SourceMapper::
 * findBySyncEnabled (only sources with sync switched on) and
 * OrganisationMapper::findList (ordered by name, paged, column filters
 * applied).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Db\Support\ConfigServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RegistrarAndListMappersDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function db(array ...$rowSets): IDBConnection
    {
        $this->queryLog   = [];
        $this->queuedRows = $rowSets;
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return $db;
    }

    public function testBindAliasesEachContract(): void
    {
        $aliases = [];
        $context = $this->createStub(IRegistrationContext::class);
        $context->method('registerServiceAlias')->willReturnCallback(
            static function (string $alias, string $target) use (&$aliases): void {
                $aliases[$alias] = $target;
            }
        );

        DbRegistrar::bind($context, ['A\\Contract' => 'A\\Impl', 'B\\Contract' => 'B\\Impl']);
        DbRegistrar::bind($context, []);

        $this->assertSame(['A\\Contract' => 'A\\Impl', 'B\\Contract' => 'B\\Impl'], $aliases);
    }

    public function testRegisterAliasesEveryCoreBinding(): void
    {
        $aliases = [];
        $context = $this->createStub(IRegistrationContext::class);
        $context->method('registerServiceAlias')->willReturnCallback(
            static function (string $alias, string $target) use (&$aliases): void {
                $aliases[$alias] = $target;
            }
        );

        DbRegistrar::register($context);

        $this->assertNotSame([], DbRegistrar::BINDINGS);
        $this->assertSame(DbRegistrar::BINDINGS, $aliases);
    }

    public function testFindBySyncEnabled(): void
    {
        $mapper = new SourceMapper(
            $this->db([['id' => 2, 'sync_enabled' => true]]),
            new TenancyServices(
                $this->createStub(OrganisationMapperInterface::class),
                $this->createStub(IUserSession::class),
                $this->createStub(IGroupManager::class)
            ),
            $this->createStub(EntityEventsInterface::class),
            $this->createStub(IAppConfig::class)
        );

        $sources = $mapper->findBySyncEnabled();

        $this->assertSame(2, $sources[0]->getId());
        $this->assertContains('#1 param :p1 = true, ' . IQueryBuilder::PARAM_BOOL, $this->queryLog);
        $this->assertContains('#1 expr.eq(sync_enabled, :p1, NULL)', $this->queryLog);
    }

    public function testOrganisationFindListOrdersPagesAndFilters(): void
    {
        $mapper = new OrganisationMapper(
            $this->db([['id' => 1, 'name' => 'Gemeente Zuiddrecht']]),
            $this->createStub(LoggerInterface::class),
            $this->createStub(EntityEventsInterface::class),
            new ConfigServices($this->createStub(IAppConfig::class), $this->createStub(IConfig::class))
        );

        $list = $mapper->findList(new ListQuery(limit: 30, offset: 60, filters: ['parent' => 'IS NULL']));

        $this->assertSame('Gemeente Zuiddrecht', $list[0]->getName());
        $this->assertContains('#1 orderBy(name, ASC)', $this->queryLog);
        $this->assertContains('#1 setMaxResults(30)', $this->queryLog);
        $this->assertContains('#1 setFirstResult(60)', $this->queryLog);
        $this->assertContains('#1 expr.isNull(parent)', $this->queryLog);
    }
}
