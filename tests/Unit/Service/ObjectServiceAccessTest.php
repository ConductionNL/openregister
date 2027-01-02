<?php

/**
 * Pins that ObjectService::findSilent takes the access scoping by name, and that it wins over the legacy flags.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectSearchServices;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

#[CoversClass(ObjectService::class)]
class ObjectServiceAccessTest extends TestCase
{
    /**
     * The access pairs findSilent must hand its read handler.
     *
     * @return array<string, array{0: ?ObjectAccess, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function accessProvider(): array
    {
        return [
            'no access uses the flags as given'    => [null, false, true, false, true],
            'unscoped overrides scoped flags'      => [ObjectAccess::Unscoped, true, true, false, false],
            'scoped overrides unscoped flags'      => [ObjectAccess::Scoped, false, false, true, true],
            'rbac only overrides the flags'        => [ObjectAccess::RbacOnly, false, true, true, false],
            'tenancy only overrides the flags'     => [ObjectAccess::TenancyOnly, true, false, false, true],
        ];
    }

    #[DataProvider('accessProvider')]
    public function testFindSilentResolvesItsAccessFromTheNamedScopeBeforeTheFlags(
        ?ObjectAccess $access,
        bool $rbac,
        bool $multitenancy,
        bool $expectedRbac,
        bool $expectedMultitenancy
    ): void {
        $seen    = null;
        $handler = $this->createMock(GetObject::class);
        $handler->method('findSilent')->willReturnCallback(
            function (ObjectFindRequest $request) use (&$seen): ObjectEntity {
                $seen = $request;
                return new ObjectEntity();
            }
        );

        $service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(ObjectService::class, 'read'))->setValue(
            $service,
            new ObjectReadServices(
                getHandler: $handler,
                renderHandler: $this->createMock(RenderObject::class),
                relationHandler: $this->createMock(RelationHandler::class)
            )
        );

        $service->findSilent('id', null, $rbac, $multitenancy, $access);

        $this->assertInstanceOf(ObjectFindRequest::class, $seen);
        $this->assertSame($expectedRbac, $seen->rbac);
        $this->assertSame($expectedMultitenancy, $seen->multitenancy);
    }

    #[DataProvider('accessProvider')]
    public function testSearchObjectsPaginatedHandsTheQueryHandlerTheNamedScopeBeforeTheFlags(
        ?ObjectAccess $access,
        bool $rbac,
        bool $multitenancy,
        bool $expectedRbac,
        bool $expectedMultitenancy
    ): void {
        $seen         = [];
        $queryHandler = $this->createMock(QueryHandler::class);
        $queryHandler->method('searchObjectsPaginatedDatabase')->willReturnCallback(
            function (array $query, bool $_rbac, bool $_multitenancy) use (&$seen): array {
                $seen = [$_rbac, $_multitenancy];
                return ['results' => [], 'total' => 0];
            }
        );

        $service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(ObjectService::class, 'search'))->setValue(
            $service,
            new ObjectSearchServices(
                searchQueryHandler: $this->createMock(SearchQueryHandler::class),
                queryHandler: $queryHandler,
                facetHandler: $this->createMock(FacetHandler::class)
            )
        );

        try {
            $service->searchObjectsPaginated([], $rbac, $multitenancy, new SearchOptions(), $access);
        } catch (\Throwable) {
            // Later steps (search trail, logging) need collaborators this test does not build.
        }

        $this->assertSame([$expectedRbac, $expectedMultitenancy], $seen);
    }

    #[DataProvider('accessProvider')]
    public function testFindChecksPermissionWithTheNamedScopeBeforeTheFlags(
        ?ObjectAccess $access,
        bool $rbac,
        bool $multitenancy,
        bool $expectedRbac,
        bool $expectedMultitenancy
    ): void {
        $seen    = null;
        $handler = $this->createMock(GetObject::class);
        $handler->method('find')->willReturnCallback(
            function (ObjectFindRequest $request) use (&$seen, $expectedMultitenancy): ObjectEntity {
                $seen   = ['multitenancy' => $request->multitenancy];
                $object = new ObjectEntity();
                $object->setSchema('1');
                $object->setRegister('1');
                return $object;
            }
        );
        $permissions = $this->createMock(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);
        $permissions->method('checkPermission')->willReturnCallback(
            function (mixed $schema, mixed $action, mixed $options, bool $_rbac) use (&$seen): void {
                $seen['rbac'] = $_rbac;
            }
        );

        $service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
        foreach (
            [
                'read'              => new ObjectReadServices(
                    getHandler: $handler,
                    renderHandler: $this->createMock(RenderObject::class),
                    relationHandler: $this->createMock(RelationHandler::class)
                ),
                'permissionHandler' => $permissions,
                'schemaMapper'      => $this->createMock(\OCA\OpenRegister\Db\SchemaMapper::class),
                'registerMapper'    => $this->createMock(\OCA\OpenRegister\Db\RegisterMapper::class),
                'logger'            => $this->createMock(\Psr\Log\LoggerInterface::class),
            ] as $name => $value
        ) {
            (new ReflectionProperty(ObjectService::class, $name))->setValue($service, $value);
        }

        $service->find('id', new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions(render: false), $rbac, $multitenancy, $access);

        $this->assertSame($expectedRbac, $seen['rbac'] ?? null);
        $this->assertSame($expectedMultitenancy, $seen['multitenancy'] ?? null);
    }
}
