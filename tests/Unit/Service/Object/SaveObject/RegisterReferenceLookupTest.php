<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Resolving a register reference in an object being saved, directly: an id
 * or uuid first, then a case-insensitive slug among all registers, then the
 * slug as a lookup without RBAC or tenancy; nothing when all three fail.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RegisterReferenceLookupTest extends TestCase
{
    private function register(int $id, string $slug): Register
    {
        $register = new Register();
        $register->setId($id);
        $register->setSlug($slug);

        return $register;
    }

    public function testAnEmptyReferenceIsNothing(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->expects(self::never())->method('find');

        self::assertNull((new RegisterReferenceLookup($mapper))->find(''));
    }

    public function testANumericIdIsFoundDirectly(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->expects(self::once())->method('find')->with('5')->willReturn($this->register(5, 'zaken'));
        $mapper->expects(self::never())->method('findAll');

        self::assertSame('5', (new RegisterReferenceLookup($mapper))->find('5'));
    }

    public function testASlugMatchesAmongAllRegistersIgnoringCaseAndPath(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->expects(self::never())->method('find');
        $mapper->method('findAll')->willReturn([$this->register(1, 'besluiten'), $this->register(2, 'Zaken')]);

        self::assertSame('2', (new RegisterReferenceLookup($mapper))->find('https://nc/api/registers/zaken'));
    }

    public function testAnUnknownIdFallsThroughToTheSlugLookups(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->method('findAll')->willReturn([]);
        $mapper->expects(self::exactly(2))->method('find')->willReturnCallback(
            function (string|int $id, bool $_rbac = true, bool $_multitenancy = true): Register {
                if ($_rbac === true) {
                    throw new DoesNotExistException('no such id');
                }

                return $this->register(9, 'nine');
            }
        );

        self::assertSame('9', (new RegisterReferenceLookup($mapper))->find('9'));
    }

    public function testTheLastLookupIgnoresRbacAndTenancy(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->method('findAll')->willThrowException(new RuntimeException('listing failed'));
        $mapper->expects(self::once())->method('find')->with('archief', false, false)->willReturn($this->register(3, 'archief'));

        self::assertSame('3', (new RegisterReferenceLookup($mapper))->find('archief'));
    }

    public function testNothingFoundIsNull(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->method('findAll')->willReturn([$this->register(1, 'besluiten')]);
        $mapper->method('find')->willThrowException(new DoesNotExistException('none'));

        self::assertNull((new RegisterReferenceLookup($mapper))->find('onbekend'));
    }
}
