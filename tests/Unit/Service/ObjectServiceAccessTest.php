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
use OCA\OpenRegister\Service\Object\GetObject;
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
}
