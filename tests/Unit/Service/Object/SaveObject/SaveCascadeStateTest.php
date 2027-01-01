<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for SaveCascadeState, what the cascades of one save collect,
 * which no test named: a fresh state has collected nothing, it keeps the
 * sub-objects, permission scopes and orphans the cascades add, and SaveObject
 * hands out one lazily built state, also to a handler made without its
 * constructor.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCascadeState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCascadeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
class SaveCascadeStateTest extends TestCase
{
    public function testAFreshStateHasCollectedNothing(): void
    {
        $state = new SaveCascadeState();

        $this->assertSame([], $state->createdSubObjects);
        $this->assertSame([], $state->cascadeScopes);
        $this->assertSame([], $state->pendingOrphans);
    }

    public function testAStateKeepsWhatTheCascadesAdd(): void
    {
        $state = new SaveCascadeState();

        $state->createdSubObjects['child-1'] = ['name' => 'Bijlage'];
        $state->cascadeScopes[]              = true;
        $state->cascadeScopes[]              = false;
        $state->pendingOrphans['parent-1'][] = [['orphan-1', 'orphan-2'], ['property' => 'bijlagen']];

        $this->assertSame(['child-1' => ['name' => 'Bijlage']], $state->createdSubObjects);
        $this->assertSame([true, false], $state->cascadeScopes, 'outermost save first');
        $this->assertSame(
            ['parent-1' => [[['orphan-1', 'orphan-2'], ['property' => 'bijlagen']]]],
            $state->pendingOrphans
        );

        array_pop($state->cascadeScopes);
        $this->assertSame([true], $state->cascadeScopes, 'an inner save leaving restores the outer scope');
    }

    public function testSaveObjectHandsOutOneStateEvenWithoutItsConstructor(): void
    {
        $save    = (new ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
        $cascade = new ReflectionMethod(SaveObject::class, 'cascade');

        $first = $cascade->invoke($save);
        $this->assertInstanceOf(SaveCascadeState::class, $first);
        $this->assertSame([], $first->createdSubObjects);

        $first->createdSubObjects['child-1'] = [];
        $this->assertSame($first, $cascade->invoke($save), 'every cascade of the save collects into the same state');
        $this->assertArrayHasKey('child-1', $cascade->invoke($save)->createdSubObjects);
    }

    public function testTwoSaveHandlersDoNotShareAState(): void
    {
        $class   = new ReflectionClass(SaveObject::class);
        $cascade = new ReflectionMethod(SaveObject::class, 'cascade');

        $one = $cascade->invoke($class->newInstanceWithoutConstructor());
        $two = $cascade->invoke($class->newInstanceWithoutConstructor());

        $one->cascadeScopes[] = true;
        $this->assertNotSame($one, $two);
        $this->assertSame([], $two->cascadeScopes);
    }
}
