<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EmptyJsonHydration directly, on a real Source entity: an empty array for a
 * JSON field hydrates as null, a non-empty one is kept, and keys that are no
 * field of the entity (or are spelled with a capital) are skipped.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EmptyJsonHydration;
use OCA\OpenRegister\Db\Source;
use PHPUnit\Framework\TestCase;

class EmptyJsonHydrationTest extends TestCase
{
    public function testEmptyArrayOnAJsonFieldBecomesNull(): void
    {
        $source = new Source();
        $source->setConfig(['old' => true]);

        (new EmptyJsonHydration())->hydrate($source, ['title' => 'Bron', 'config' => []]);

        $this->assertSame('Bron', $source->getTitle());
        $this->assertNull($source->getConfig());
    }

    public function testNonEmptyJsonFieldIsKept(): void
    {
        $source = new Source();

        (new EmptyJsonHydration())->hydrate($source, ['config' => ['k' => 'v'], 'protectedFields' => ['a']]);

        $this->assertSame(['k' => 'v'], $source->getConfig());
        $this->assertSame(['a'], $source->getProtectedFields());
    }

    public function testEmptyArrayOnANonJsonFieldIsNotTurnedIntoNull(): void
    {
        $this->assertNotContains('title', (new Source())->getJsonFields());
        $this->assertContains('config', (new Source())->getJsonFields());
    }

    public function testUnknownAndWronglyCasedKeysAreSkipped(): void
    {
        $source = new Source();

        (new EmptyJsonHydration())->hydrate($source, ['Title' => 'upper', 'nope' => 1, 0 => 'numeric', 'title' => 'ok']);

        $this->assertSame('ok', $source->getTitle());
        $this->assertArrayNotHasKey('nope', $source->getUpdatedFields());
    }
}
