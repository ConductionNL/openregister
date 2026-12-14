<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The facts of one object write, directly: the given register and schema
 * win, otherwise the object's own, as integers.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ObjectChange;
use PHPUnit\Framework\TestCase;

class ObjectChangeTest extends TestCase
{
    private function object(): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setRegister('4');
        $object->setSchema('12');

        return $object;
    }

    public function testItStartsWithoutRegisterOrSchema(): void
    {
        $change = new ObjectChange(null, 'create');

        self::assertSame(['operation' => 'create', 'registerId' => null, 'schemaId' => null], $change->facts());
    }

    public function testTheObjectsOwnRegisterAndSchemaAreUsedAsIntegers(): void
    {
        $object = $this->object();
        $change = (new ObjectChange($object, 'update'))->within(null, null);

        self::assertSame($object, $change->object);
        self::assertSame(['operation' => 'update', 'registerId' => 4, 'schemaId' => 12], $change->facts());
    }

    public function testGivenIdsWinOverTheObjects(): void
    {
        $change = (new ObjectChange($this->object(), 'delete'))->within(7, 9);

        self::assertSame(['operation' => 'delete', 'registerId' => 7, 'schemaId' => 9], $change->facts());
    }

    public function testWithoutAnObjectOnlyGivenIdsCount(): void
    {
        $change = new ObjectChange(null, 'delete');

        self::assertSame($change, $change->within(7, null));
        self::assertSame(['operation' => 'delete', 'registerId' => 7, 'schemaId' => null], $change->facts());
    }
}
