<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of SaveLookups::registerWithId, which no test called by
 * name: no register answers a pair of nulls, an entity is remembered so a
 * later lookup by its id reads nothing, an id is looked up once and then
 * served from the request cache.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\SaveLookups;
use PHPUnit\Framework\TestCase;

class SaveLookupsRegisterWithIdDirectTest extends TestCase
{
    public function testNoRegisterIsAPairOfNulls(): void
    {
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects($this->never())->method('find');

        $this->assertSame([null, null], (new SaveLookups($this->createMock(SchemaMapperInterface::class), $registers))->registerWithId(null));
    }

    public function testAnEntityIsRememberedForLaterLookups(): void
    {
        $register = new Register();
        $register->setId(3);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects($this->never())->method('find');
        $lookups = new SaveLookups($this->createMock(SchemaMapperInterface::class), $registers);

        $this->assertSame([$register, 3], $lookups->registerWithId($register));
        $this->assertSame($register, $lookups->register(3));
        $this->assertSame($register, $lookups->register('3'));
    }

    public function testAnIdIsLookedUpOnce(): void
    {
        $register = new Register();
        $register->setId(5);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects($this->once())->method('find')->with(5)->willReturn($register);
        $lookups = new SaveLookups($this->createMock(SchemaMapperInterface::class), $registers);

        $this->assertSame([$register, 5], $lookups->registerWithId(5));
        $this->assertSame([$register, 5], $lookups->registerWithId(5));
    }
}
