<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LogObjectInTable::find directly: the object is looked up in its own
 * table with deleted rows included and without RBAC or tenancy; when that is
 * ambiguous, the single live holder wins, and with none the ambiguity stands.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\LogObjectInTable;
use OCA\OpenRegister\Service\TableObjectRef;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\TestCase;

class LogObjectInTableTest extends TestCase
{
    private function ref(): TableObjectRef
    {
        return new TableObjectRef('zaak-1', new RegisterSchema(new Register(), new Schema()));
    }

    public function testFindsInTheTableIncludingDeletedWithoutAccessChecks(): void
    {
        $ref    = $this->ref();
        $object = new ObjectEntity();
        $mapper = $this->createMock(MagicTableRowReaderInterface::class);
        $mapper->expects($this->once())->method('findInTable')->with(
            new RegisterSchema(register: $ref->table->register, schema: $ref->table->schema),
            new MagicIdentifierFind(identifier: 'zaak-1', includeDeleted: true),
            false,
            false
           )->willReturn($object);

        $this->assertSame($object, (new LogObjectInTable($mapper))->find($ref));
    }

    public function testAmbiguityFallsBackToTheSingleLiveHolder(): void
    {
        $live   = new ObjectEntity();
        $mapper = $this->createMock(MagicTableRowReaderInterface::class);
        $mapper->expects($this->exactly(2))->method('findInTable')->willReturnCallback(
            static function (...$args) use ($live): ObjectEntity {
                if ($args[1]->includeDeleted === true) {
                    throw new MultipleObjectsReturnedException('two rows');
                }

                return $live;
            }
        );

        $this->assertSame($live, (new LogObjectInTable($mapper))->find($this->ref()));
    }

    public function testNoLiveHolderRethrowsTheAmbiguity(): void
    {
        $ambiguous = new MultipleObjectsReturnedException('two deleted rows');
        $mapper    = $this->createMock(MagicTableRowReaderInterface::class);
        $mapper->method('findInTable')->willReturnCallback(
            static function (...$args) use ($ambiguous): ObjectEntity {
                if ($args[1]->includeDeleted === true) {
                    throw $ambiguous;
                }

                throw new DoesNotExistException('none live');
            }
        );

        try {
            (new LogObjectInTable($mapper))->find($this->ref());
            $this->fail('no exception');
        } catch (MultipleObjectsReturnedException $thrown) {
            $this->assertSame($ambiguous, $thrown);
        }
    }

    public function testNotFoundIsNotSwallowed(): void
    {
        $mapper = $this->createMock(MagicTableRowReaderInterface::class);
        $mapper->method('findInTable')->willThrowException(new DoesNotExistException('gone'));

        $this->expectException(DoesNotExistException::class);

        (new LogObjectInTable($mapper))->find($this->ref());
    }
}
