<?php

/**
 * LinkedEntryLookupTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\LinkedEntryLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkedEntryLookup::class)]
class LinkedEntryLookupTest extends TestCase
{
    public function testTheKeyJoinsTheTypeAndTheSerialisedId(): void
    {
        $lookup = new LinkedEntryLookup(type: 'mail', build: static fn (mixed $id): array => []);

        $this->assertSame(expected: 'mail:i:7;', actual: $lookup->key(id: 7));
        $this->assertSame(expected: 'mail:s:1:"7";', actual: $lookup->key(id: '7'));
    }

    public function testTheSameIdOfAnotherTypeGetsAnotherKey(): void
    {
        $build = static fn (mixed $id): array => [];

        $this->assertNotSame(
            expected: (new LinkedEntryLookup(type: 'mail', build: $build))->key(id: 3),
            actual: (new LinkedEntryLookup(type: 'note', build: $build))->key(id: 3)
        );
    }

    public function testTheEntryIsWhatTheBuilderMakesOfTheId(): void
    {
        $lookup = new LinkedEntryLookup(type: 'deck', build: static fn (mixed $id): array => ['id' => $id, 'type' => 'deck']);

        $this->assertSame(expected: ['id' => 12, 'type' => 'deck'], actual: $lookup->entry(id: 12));
    }
}
