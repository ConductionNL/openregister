<?php

/**
 * Direct tests for small AppHost carriers whose public methods no test called.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\AppContainerLocator;
use OCA\OpenRegister\AppHost\Observability\AppProviderResolver;
use OCA\OpenRegister\AppHost\Observability\AppStateHealthChecks;
use OCA\OpenRegister\AppHost\Observability\DescriptorValue;
use OCA\OpenRegister\AppHost\Observability\HealthCheckDescriptor;
use OCA\OpenRegister\AppHost\Observability\HealthCheckTarget;
use OCA\OpenRegister\AppHost\Observability\LocalHealthChecks;
use OCA\OpenRegister\AppHost\Observability\StorageHealthChecks;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRelease;
use OCA\OpenRegister\AppHost\Service\StoreSearch;
use OCA\OpenRegister\AppHost\Service\StoreSearchCache;
use OCA\OpenRegister\AppHost\Service\StoreSearchKey;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * ScheduleRelease::applicationUuid, StoreSearch::filters, StoreSearchCache::remember, AppProviderResolver,
 * DescriptorValue::describe and LocalHealthChecks::run.
 */
class AppHostSmallCarriersDirectTest extends TestCase
{
    /**
     * The application uuid is the application object's uuid, as a string.
     *
     * @return void
     */
    public function testScheduleReleaseApplicationUuid(): void
    {
        $app = new ObjectEntity();
        $app->setUuid('app-1');

        self::assertSame('app-1', (new ScheduleRelease(application: $app, manifest: [], publisher: null))->applicationUuid());
        self::assertSame('', (new ScheduleRelease(application: new ObjectEntity(), manifest: [], publisher: null))->applicationUuid());
    }//end testScheduleReleaseApplicationUuid()

    /**
     * Filters carry trimmed search text and kind, and leave out blank ones.
     *
     * @return void
     */
    public function testStoreSearchFilters(): void
    {
        self::assertSame(['_search' => 'zaak', 'kind' => 'app'], (new StoreSearch(query: ' zaak ', kind: " app\n"))->filters());
        self::assertSame([], (new StoreSearch(query: '  ', kind: ''))->filters());
        self::assertSame([], (new StoreSearch())->filters());
        self::assertSame(['kind' => 'widget'], (new StoreSearch(kind: 'widget'))->filters());
    }//end testStoreSearchFilters()

    /**
     * A fresh answer is fetched once and kept; the second call reads it back.
     *
     * @return void
     */
    public function testStoreSearchCacheKeepsTheAnswer(): void
    {
        $store = [];
        $cache = $this->createMock(ICache::class);
        $cache->method('get')->willReturnCallback(static function (string $key) use (&$store) {
            return ($store[$key] ?? null);
        });
        $cache->method('set')->willReturnCallback(static function (string $key, $value, int $ttl) use (&$store): bool {
            $store[$key] = $value;
            self::assertSame(60, $ttl);
            return true;
        });
        $factory = $this->createMock(ICacheFactory::class);
        $factory->method('isAvailable')->willReturn(true);
        $factory->expects(self::once())->method('createDistributed')->with('openregister_store_search')->willReturn($cache);

        $fetches = 0;
        $fetch   = static function () use (&$fetches): array {
            $fetches++;
            return ['outcome' => 'ok', 'cards' => [['id' => 'a']]];
        };

        $kept = new StoreSearchCache($factory);
        self::assertSame(['outcome' => 'ok', 'cards' => [['id' => 'a']]], $kept->remember(new StoreSearchKey('appstore', ['q', 'zaak']), $fetch));
        self::assertSame(['outcome' => 'ok', 'cards' => [['id' => 'a']]], $kept->remember(new StoreSearchKey('appstore', ['q', 'zaak']), $fetch));
        self::assertSame(1, $fetches);
        self::assertSame(['appstore:'.hash('xxh128', 'q|zaak')], array_keys($store));

        $kept->remember(new StoreSearchKey('appstore', ['q', 'besluit']), $fetch);
        self::assertSame(2, $fetches);
    }//end testStoreSearchCacheKeepsTheAnswer()

    /**
     * A kept value that is not a complete answer is fetched again.
     *
     * @return void
     */
    public function testStoreSearchCacheRefetchesBrokenEntries(): void
    {
        $cache = $this->createMock(ICache::class);
        $cache->method('get')->willReturn('{"outcome":"ok"}');
        $factory = $this->createMock(ICacheFactory::class);
        $factory->method('isAvailable')->willReturn(true);
        $factory->method('createDistributed')->willReturn($cache);

        $answer = ['outcome' => 'fresh', 'cards' => []];
        self::assertSame($answer, (new StoreSearchCache($factory))->remember(new StoreSearchKey('a'), static fn (): array => $answer));
    }//end testStoreSearchCacheRefetchesBrokenEntries()

    /**
     * Without a cache, or with an unavailable one, every call fetches.
     *
     * @return void
     */
    public function testStoreSearchCacheWithoutCacheAlwaysFetches(): void
    {
        $factory = $this->createMock(ICacheFactory::class);
        $factory->method('isAvailable')->willReturn(false);
        $factory->expects(self::never())->method('createDistributed');

        foreach ([new StoreSearchCache(), new StoreSearchCache($factory)] as $kept) {
            $fetches = 0;
            $fetch   = static function () use (&$fetches): array {
                $fetches++;
                return ['outcome' => 'ok', 'cards' => []];
            };
            $kept->remember(new StoreSearchKey('a', ['x']), $fetch);
            $kept->remember(new StoreSearchKey('a', ['x']), $fetch);
            self::assertSame(2, $fetches);
        }
    }//end testStoreSearchCacheWithoutCacheAlwaysFetches()

    /**
     * The provider is read from the app's container under '<interface>::<app>' and must implement the interface.
     *
     * @return void
     */
    public function testAppProviderResolverResolves(): void
    {
        $provider = new \ArrayObject();
        $own      = $this->createMock(ContainerInterface::class);
        $appC     = $this->createMock(ContainerInterface::class);
        $appC->method('has')->willReturnCallback(static fn (string $id): bool => in_array($id, ['Countable::dossiq', 'Iterator::dossiq'], true));
        $appC->method('get')->willReturnCallback(static fn (string $id): object => $id === 'Countable::dossiq' ? $provider : new stdClass());

        $locator = $this->createMock(AppContainerLocator::class);
        $locator->method('findOr')->willReturnCallback(static fn (string $appId, ContainerInterface $fallback): ContainerInterface => $appId === 'dossiq' ? $appC : $fallback);

        $resolver = new AppProviderResolver($own, $locator);

        self::assertSame($provider, $resolver->resolve('dossiq', \Countable::class));
        self::assertNull($resolver->resolve('dossiq', \Iterator::class));
        self::assertNull($resolver->resolve('dossiq', \Stringable::class));
        self::assertSame($own, $resolver->own());
    }//end testAppProviderResolverResolves()

    /**
     * Scalars describe as their string; anything else as its type.
     *
     * @return void
     */
    public function testDescriptorValueDescribe(): void
    {
        self::assertSame('5', DescriptorValue::describe(5));
        self::assertSame('abc', DescriptorValue::describe('abc'));
        self::assertSame('1', DescriptorValue::describe(true));
        self::assertSame('array', DescriptorValue::describe([1]));
        self::assertSame('NULL', DescriptorValue::describe(null));
        self::assertSame('object', DescriptorValue::describe(new stdClass()));
    }//end testDescriptorValueDescribe()

    /**
     * Each local check type runs its own probe; an unknown type runs nothing.
     *
     * @return void
     */
    public function testLocalHealthChecksDispatchByType(): void
    {
        $storage = $this->createMock(StorageHealthChecks::class);
        $storage->method('database')->willReturn(['db']);
        $storage->method('filesystem')->willReturn(['fs']);
        $state = $this->createMock(AppStateHealthChecks::class);
        $state->method('appEnabled')->willReturnCallback(static fn (string $app): array => ['enabled', $app]);
        $state->method('appConfig')->willReturnCallback(static fn (string $appId, HealthCheckDescriptor $d): array => ['config', $appId, $d->key]);

        $checks = new LocalHealthChecks($storage, $state);
        $target = new HealthCheckTarget(app: 'dossiq', key: 'mode');

        self::assertSame(['db'], $checks->run('pipelinq', new HealthCheckDescriptor('a', 'database', 'critical')));
        self::assertSame(['fs'], $checks->run('pipelinq', new HealthCheckDescriptor('b', 'filesystem', 'critical')));
        self::assertSame(['enabled', 'dossiq'], $checks->run('pipelinq', new HealthCheckDescriptor('c', 'appEnabled', 'warning', $target)));
        self::assertSame(['config', 'pipelinq', 'mode'], $checks->run('pipelinq', new HealthCheckDescriptor('d', 'appConfig', 'warning', $target)));
        self::assertNull($checks->run('pipelinq', new HealthCheckDescriptor('e', 'http', 'warning')));
    }//end testLocalHealthChecksDispatchByType()
}//end class
