<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of ConsumerMapper::insert and ::findPage, which no test called
 * by name: an inserted consumer's secret is sealed in the write and open again
 * on the returned entity; a page bounds limit and offset, applies the column
 * filters and opens stored secrets on read.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapper;
use OCA\OpenRegister\Db\Support\SecretAtRest;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;

class ConsumerMapperDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function mapper(): ConsumerMapper
    {
        $this->queryLog = [];
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(
            function (): IQueryBuilder {
                $qb = $this->recordingBuilder();
                $qb->method('getLastInsertId')->willReturn(21);
                return $qb;
            }
        );
        $crypto = $this->createStub(ICrypto::class);
        $crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'E(' . $plain . ')');
        $crypto->method('decrypt')->willReturnCallback(static fn (string $cipher): string => substr($cipher, 2, -1));

        return new ConsumerMapper($db, new SecretAtRest($crypto));
    }

    private function logged(string $needle): bool
    {
        foreach ($this->queryLog as $line) {
            if (str_contains($line, $needle) === true) {
                return true;
            }
        }

        return false;
    }

    public function testInsertSealsForTheWriteAndReturnsItOpen(): void
    {
        $consumer = new Consumer();
        $consumer->setName('Portaal');
        $consumer->setAuthorizationConfiguration(['apiKey' => 'k-1']);

        $saved = $this->mapper()->insert($consumer);

        $this->assertSame(21, $saved->getId());
        $this->assertSame(['apiKey' => 'k-1'], $saved->getAuthorizationConfiguration());
        $this->assertTrue($this->logged('"apiKey":"orenc:v1:E(k-1)"'));
        $this->assertFalse($this->logged('"apiKey":"k-1"'));
    }

    public function testFindPageBoundsFiltersAndOpens(): void
    {
        $mapper = $this->mapper();
        $this->queuedRows = [[['id' => 4, 'name' => 'Portaal', 'authorization_configuration' => '{"apiKey":"orenc:v1:E(k-4)"}']]];

        $page = $mapper->findPage(new ListQuery(limit: 25, offset: 50, filters: ['user_id' => 'IS NULL']));

        $this->assertSame(['apiKey' => 'k-4'], $page[0]->getAuthorizationConfiguration());
        $this->assertTrue($this->logged('setMaxResults(25)'));
        $this->assertTrue($this->logged('setFirstResult(50)'));
        $this->assertTrue($this->logged('isNull(user_id)'));
    }
}
