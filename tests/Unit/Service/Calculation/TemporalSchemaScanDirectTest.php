<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of TemporalSchemaScan::registers and ::registerOf, which no
 * test called by name: registers are read without RBAC or tenancy and a
 * failure yields none with a warning; a schema's register is the first whose
 * schema list holds its id, numeric strings included, else null.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaScan;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

class TemporalSchemaScanDirectTest extends TestCase
{
    private function register(int $id, array $schemas): Register
    {
        $register = new Register();
        $register->setId($id);
        $register->setSchemas($schemas);
        return $register;
    }

    public function testRegistersAreReadUnscopedAndFailSoftly(): void
    {
        $mapper = $this->createMock(RegisterMapperInterface::class);
        $mapper->expects($this->once())->method('findAll')
            ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), false, false)
            ->willReturn([$this->register(1, [])]);
        $catalog = $this->createStub(SchemaCatalogInterface::class);
        $catalog->method('registers')->willReturn($mapper);

        $this->assertCount(1, (new TemporalSchemaScan($catalog, new NullLogger()))->registers());

        $failing = $this->createStub(RegisterMapperInterface::class);
        $failing->method('findAll')->willThrowException(new RuntimeException('db down'));
        $catalog = $this->createStub(SchemaCatalogInterface::class);
        $catalog->method('registers')->willReturn($failing);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('register enumeration failed: db down'));

        $this->assertSame([], (new TemporalSchemaScan($catalog, $logger))->registers());
    }

    public function testRegisterOfFindsTheFirstHolder(): void
    {
        $scan   = new TemporalSchemaScan($this->createStub(SchemaCatalogInterface::class), new NullLogger());
        $schema = new Schema();
        $schema->setId(9);
        $first  = $this->register(1, [4, 5]);
        $second = $this->register(2, ['9', 10]);
        $third  = $this->register(3, [9]);

        $this->assertSame($second, $scan->registerOf($schema, [$first, $second, $third]));
        $this->assertNull($scan->registerOf($schema, [$first]));
        $this->assertNull($scan->registerOf($schema, []));
    }
}
