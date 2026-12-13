<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ConsumerMapper's issuer lookup (findAll filtered by name only): the second
 * consumer-token request reads the stored row from the cross-request cache,
 * sealed as stored, and opens it like any read; any write forgets it.
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapper;
use OCA\OpenRegister\Db\Support\SecretAtRest;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;

class ConsumerMapperIssuerCacheTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    /** @var array<string, mixed> */
    private array $store = [];

    private function mapper(bool $inTransaction = false): ConsumerMapper
    {
        $this->queryLog = [];
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        $db->method('inTransaction')->willReturn($inTransaction);
        $crypto = $this->createStub(ICrypto::class);
        $crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'E(' . $plain . ')');
        $crypto->method('decrypt')->willReturnCallback(static fn (string $cipher): string => substr($cipher, 2, -1));

        $cache = $this->createStub(ICache::class);
        $cache->method('get')->willReturnCallback(fn (string $key) => ($this->store[$key] ?? null));
        $cache->method('set')->willReturnCallback(function (string $key, $value): bool {
            $this->store[$key] = $value;
            return true;
        });
        $cache->method('clear')->willReturnCallback(function (): bool {
            $this->store = [];
            return true;
        });
        $factory = $this->createStub(ICacheFactory::class);
        $factory->method('isAvailable')->willReturn(true);
        $factory->method('createDistributed')->willReturn($cache);

        return new ConsumerMapper($db, new SecretAtRest($crypto), $factory);
    }

    private function queries(): int
    {
        return count(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, 'executeQuery()')));
    }

    public function testTheIssuerLookupIsReadOnceAndKeptSealed(): void
    {
        $mapper = $this->mapper();
        $this->queuedRows = [[['id' => 4, 'name' => 'Portaal', 'authorization_configuration' => '{"publicKey":"orenc:v1:E(s-4)"}']]];

        $first  = $mapper->findAll(filters: ['name' => 'Portaal']);
        $second = $mapper->findAll(filters: ['name' => 'Portaal']);

        $this->assertSame(1, $this->queries());
        $this->assertSame(['publicKey' => 's-4'], $first[0]->getAuthorizationConfiguration());
        $this->assertSame(['publicKey' => 's-4'], $second[0]->getAuthorizationConfiguration());
        $this->assertStringContainsString('orenc:v1:E(s-4)', json_encode($this->store));
        $this->assertStringNotContainsString('"s-4"', json_encode($this->store));
    }

    public function testInsideATransactionTheDatabaseAnswersAndNothingIsHeld(): void
    {
        $mapper = $this->mapper(inTransaction: true);
        $this->queuedRows = [
            [['id' => 4, 'name' => 'Portaal', 'authorization_configuration' => '{}']],
            [['id' => 4, 'name' => 'Portaal', 'authorization_configuration' => '{}']],
        ];

        $mapper->findAll(filters: ['name' => 'Portaal']);
        $mapper->findAll(filters: ['name' => 'Portaal']);

        $this->assertSame(2, $this->queries());
        $this->assertSame([], $this->store);
    }

    public function testAWriteForgetsTheIssuer(): void
    {
        $mapper = $this->mapper();
        $this->queuedRows = [
            [['id' => 4, 'name' => 'Portaal', 'authorization_configuration' => '{}']],
            [['id' => 4, 'name' => 'Portaal', 'authorization_configuration' => '{}']],
        ];

        $mapper->findAll(filters: ['name' => 'Portaal']);
        $consumer = new Consumer();
        $consumer->setName('Other');
        $mapper->insert($consumer);
        $this->assertSame([], $this->store);
    }

    public function testOtherFiltersStillPage(): void
    {
        $mapper = $this->mapper();
        $this->queuedRows = [[], []];

        $mapper->findAll(filters: ['name' => 'Portaal', 'user_id' => 'u']);
        $mapper->findAll(filters: ['name' => 'Portaal', 'user_id' => 'u']);

        $this->assertSame(2, $this->queries());
        $this->assertSame([], $this->store);
    }
}
