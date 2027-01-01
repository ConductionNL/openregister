<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for SaveHelperMemo, the helpers a save builds on first use:
 * a fresh memo holds nothing, and the cascade state SaveObject hands out is
 * the one its memo keeps.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveHelperMemo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveHelperMemo::class)]
class SaveHelperMemoTest extends TestCase
{
    public function testAFreshMemoHoldsNothing(): void
    {
        $memo = new SaveHelperMemo();

        $this->assertNull($memo->saveCalls);
        $this->assertNull($memo->referenceExistence);
        $this->assertNull($memo->referenceValidator);
        $this->assertNull($memo->relationScanner);
        $this->assertNull($memo->propertyDefaults);
        $this->assertNull($memo->orphanGuard);
        $this->assertNull($memo->cascade);
    }

    public function testTheCascadeStateOfASaveIsTheOneItsMemoKeeps(): void
    {
        $save = (new ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();

        $cascade = (new ReflectionMethod(SaveObject::class, 'cascade'))->invoke($save);
        $memo    = (new ReflectionMethod(SaveObject::class, 'memo'))->invoke($save);

        $this->assertSame($cascade, $memo->cascade, 'the save keeps its cascade state in the memo');
    }
}
