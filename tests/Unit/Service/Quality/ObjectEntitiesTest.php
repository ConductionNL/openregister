<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectEntities::in directly: only ObjectEntity instances are kept, in
 * order and re-indexed, from any iterable.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use ArrayIterator;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Quality\ObjectEntities;
use PHPUnit\Framework\TestCase;

class ObjectEntitiesTest extends TestCase
{
    public function testKeepsOnlyObjectEntitiesInOrder(): void
    {
        $first  = new ObjectEntity();
        $second = new ObjectEntity();

        $this->assertSame([$first, $second], ObjectEntities::in(['x' => $first, 'y' => ['uuid' => 'a'], 'z' => null, 'w' => $second]));
    }

    public function testReadsAnyIterable(): void
    {
        $entity = new ObjectEntity();

        $this->assertSame([$entity], ObjectEntities::in(new ArrayIterator([new \stdClass(), $entity])));
        $this->assertSame([], ObjectEntities::in([]));
    }
}
