<?php

/**
 * Unit tests for GetObjectSourceReads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistryInterface;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Service\Object\GetObjectSourceReads;
use OCA\OpenRegister\Service\Object\GetObjectSources;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectListRequest;
use OCA\OpenRegister\Service\Object\ObjectReadChecks;
use OCA\OpenRegister\Service\Object\ObjectSourceBinding;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * GetObjectSourceReads binds a virtual schema to its provider and reads through it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(GetObjectSourceReads::class)]
#[UsesClass(GetObjectSources::class)]
#[UsesClass(ObjectSourceBinding::class)]
#[UsesClass(ObjectFindRequest::class)]
#[UsesClass(ObjectListRequest::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(ReadScope::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(SourcedTable::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ObjectReadChecks::class)]
final class GetObjectSourceReadsTest extends TestCase
{

    /**
     * The registry double.
     *
     * @var ObjectSourceRegistryInterface&MockObject
     */
    private ObjectSourceRegistryInterface&MockObject $registry;

    /**
     * The logger double.
     *
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    /**
     * Set up the doubles.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->registry = $this->createMock(ObjectSourceRegistryInterface::class);
        $this->logger   = $this->createMock(LoggerInterface::class);
    }//end setUp()

    /**
     * The reads under test, with an optional permission check.
     *
     * @param PermissionCheckInterface|null $permissions The permission check, or null for none.
     *
     * @return GetObjectSourceReads
     */
    private function reads(?PermissionCheckInterface $permissions=null): GetObjectSourceReads
    {
        return new GetObjectSourceReads(
            sources: new GetObjectSources(objectSourceRegistry: $this->registry, logger: $this->logger, permissions: $permissions)
        );
    }//end reads()

    /**
     * A schema that declares the provider `remote` with one config key.
     *
     * @return Schema
     */
    private static function virtualSchema(): Schema
    {
        $schema = new Schema();
        $schema->setSlug('remote-things');
        $schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'remote', 'config' => ['endpoint' => 'e1']]]);

        return $schema;
    }//end virtualSchema()

    /**
     * A provider double that is enabled or not.
     *
     * @param bool $enabled Whether the provider is enabled.
     *
     * @return ObjectSourceProviderInterface&MockObject
     */
    private function provider(bool $enabled=true): ObjectSourceProviderInterface&MockObject
    {
        $provider = $this->createMock(ObjectSourceProviderInterface::class);
        $provider->method('isEnabled')->willReturn($enabled);

        return $provider;
    }//end provider()

    /**
     * A find request for one id.
     *
     * @param bool $rbac Whether RBAC applies.
     *
     * @return ObjectFindRequest
     */
    private static function findRequest(bool $rbac): ObjectFindRequest
    {
        return new ObjectFindRequest(id: 'x1', extend: null, files: false, checks: new ObjectReadChecks(rbac: $rbac, multitenancy: true, audit: false));
    }//end findRequest()

    /**
     * A scope without a schema, or with a schema that declares no source, has no binding.
     *
     * @return void
     */
    public function testNoBindingWithoutASchemaOrASource(): void
    {
        $this->registry->expects($this->never())->method('get');

        $this->assertNull($this->reads()->binding(scope: new ReadScope()));
        $this->assertNull($this->reads()->binding(scope: new ReadScope(schema: new Schema())));
    }//end testNoBindingWithoutASchemaOrASource()

    /**
     * A declared, enabled provider is bound with the scope's register and schema.
     *
     * @return void
     */
    public function testAnEnabledProviderIsBound(): void
    {
        $provider = $this->provider();
        $this->registry->expects($this->once())->method('get')->with('remote')->willReturn($provider);
        $this->logger->expects($this->never())->method('warning');
        $register = new Register();
        $schema   = self::virtualSchema();

        $binding = $this->reads()->binding(scope: new ReadScope(register: $register, schema: $schema));

        $this->assertSame($provider, $binding->provider);
        $this->assertSame($register, $binding->register);
        $this->assertSame($schema, $binding->schema);
    }//end testAnEnabledProviderIsBound()

    /**
     * A missing or disabled provider is bound as null, with a warning naming the schema and the provider.
     *
     * @return void
     */
    public function testAMissingOrDisabledProviderIsBoundAsNullWithAWarning(): void
    {
        $this->registry->method('get')->willReturnOnConsecutiveCalls(null, $this->provider(enabled: false));
        $this->logger->expects($this->exactly(2))
            ->method('warning')
            ->with($this->logicalAnd($this->stringContains('"remote-things"'), $this->stringContains('"remote"')));

        $scope = new ReadScope(schema: self::virtualSchema());
        $this->assertNull($this->reads()->binding(scope: $scope)->provider);
        $this->assertNull($this->reads()->binding(scope: $scope)->provider);
    }//end testAMissingOrDisabledProviderIsBoundAsNullWithAWarning()

    /**
     * A find asks the provider for the id on the bound table with the schema's source config.
     *
     * @return void
     */
    public function testFindReturnsTheProvidersObject(): void
    {
        $object   = new ObjectEntity();
        $register = new Register();
        $schema   = self::virtualSchema();
        $provider = $this->provider();
        $provider->expects($this->once())
            ->method('find')
            ->with(
                $this->callback(
                    static fn (SourcedTable $table): bool => $table->table->register === $register
                        && $table->table->schema === $schema
                        && $table->config === ['endpoint' => 'e1']
                ),
                'x1'
            )
            ->willReturn($object);

        $binding = new ObjectSourceBinding(provider: $provider, register: $register, schema: $schema);

        $this->assertSame($object, $this->reads()->find(source: $binding, request: self::findRequest(rbac: true)));
    }//end testFindReturnsTheProvidersObject()

    /**
     * An object the provider does not have, or a binding without a provider, is not found.
     *
     * @return void
     */
    public function testFindThrowsWhenThereIsNoObject(): void
    {
        $provider = $this->provider();
        $provider->method('find')->willReturn(null);
        $schema = self::virtualSchema();

        foreach ([$provider, null] as $bound) {
            try {
                $this->reads()->find(
                    source: new ObjectSourceBinding(provider: $bound, register: new Register(), schema: $schema),
                    request: self::findRequest(rbac: false)
                );
                $this->fail('A missing object must not be returned.');
            } catch (DoesNotExistException $exception) {
                $this->assertSame('Object x1 not found', $exception->getMessage());
            }
        }
    }//end testFindThrowsWhenThereIsNoObject()

    /**
     * Under RBAC an object the caller may not read is not found; without RBAC it is returned.
     *
     * @return void
     */
    public function testFindHidesAnObjectTheCallerMayNotRead(): void
    {
        $object   = new ObjectEntity();
        $provider = $this->provider();
        $provider->method('find')->willReturn($object);
        $permissions = $this->createMock(PermissionCheckInterface::class);
        $permissions->expects($this->once())
            ->method('hasPermission')
            ->with($this->callback(static fn (PermissionAsk $ask): bool => $ask->action === 'read'))
            ->willReturn(false);
        $binding = new ObjectSourceBinding(provider: $provider, register: new Register(), schema: self::virtualSchema());

        $this->assertSame($object, $this->reads(permissions: $permissions)->find(source: $binding, request: self::findRequest(rbac: false)));

        $this->expectException(DoesNotExistException::class);
        $this->reads(permissions: $permissions)->find(source: $binding, request: self::findRequest(rbac: true));
    }//end testFindHidesAnObjectTheCallerMayNotRead()

    /**
     * A list hands the provider the page, filters, sort, search and selected ids, and returns its rows.
     *
     * @return void
     */
    public function testFindAllPassesTheQueryAndReturnsTheRows(): void
    {
        $rows     = [new ObjectEntity()];
        $provider = $this->provider();
        $provider->expects($this->once())
            ->method('findAll')
            ->with(
                $this->isInstanceOf(SourcedTable::class),
                [
                    'limit'   => 10,
                    'offset'  => 20,
                    'filters' => ['status' => 'open'],
                    'sort'    => ['title' => 'DESC'],
                    'search'  => 'waag',
                    'ids'     => ['a', 'b'],
                ]
            )
            ->willReturn($rows);
        $request = new ObjectListRequest(
            query: new ListQuery(limit: 10, offset: 20, filters: ['status' => 'open'], sort: ['title' => 'DESC'], search: 'waag'),
            selection: new ObjectSelection(ids: ['a', 'b'])
        );

        $binding = new ObjectSourceBinding(provider: $provider, register: new Register(), schema: self::virtualSchema());

        $this->assertSame($rows, $this->reads()->findAll(source: $binding, request: $request));
    }//end testFindAllPassesTheQueryAndReturnsTheRows()

    /**
     * An unbounded list passes no limit, and a binding without a provider lists nothing.
     *
     * @return void
     */
    public function testFindAllUnboundedAndWithoutAProvider(): void
    {
        $provider = $this->provider();
        $provider->expects($this->once())
            ->method('findAll')
            ->with($this->anything(), $this->callback(static fn (array $query): bool => $query['limit'] === null && $query['ids'] === null))
            ->willReturn([]);
        $schema = self::virtualSchema();

        $this->assertSame([], $this->reads()->findAll(source: new ObjectSourceBinding(provider: $provider, register: new Register(), schema: $schema), request: new ObjectListRequest()));
        $this->assertSame([], $this->reads()->findAll(source: new ObjectSourceBinding(provider: null, register: new Register(), schema: $schema), request: new ObjectListRequest()));
    }//end testFindAllUnboundedAndWithoutAProvider()

    /**
     * A find without a register is not found, and the provider is not asked.
     *
     * @return void
     */
    public function testFindWithoutARegisterIsNotFound(): void
    {
        $provider = $this->provider();
        $provider->expects($this->never())->method('find');
        $binding = new ObjectSourceBinding(provider: $provider, register: null, schema: self::virtualSchema());

        $this->expectException(DoesNotExistException::class);
        $this->expectExceptionMessage('Object x1 not found');

        $this->reads()->find(source: $binding, request: self::findRequest(rbac: true));
    }//end testFindWithoutARegisterIsNotFound()

    /**
     * A list without a register is empty, and the provider is not asked.
     *
     * @return void
     */
    public function testFindAllWithoutARegisterIsEmpty(): void
    {
        $provider = $this->provider();
        $provider->expects($this->never())->method('findAll');
        $binding = new ObjectSourceBinding(provider: $provider, register: null, schema: self::virtualSchema());

        $this->assertSame([], $this->reads()->findAll(source: $binding, request: new ObjectListRequest()));
    }//end testFindAllWithoutARegisterIsEmpty()
}//end class
