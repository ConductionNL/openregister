<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The value objects ObjectIndexMapper writes and looks up with carry what they are given.
 *
 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectIndexEntry;
use OCA\OpenRegister\Db\ObjectIndexProbe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ObjectIndexEntry::class)]
#[CoversClass(ObjectIndexProbe::class)]
class ObjectIndexEntryAndProbeTest extends TestCase
{
    public function testAnEntryCarriesTheTableIdsTheUuidAndTheValues(): void
    {
        $entry = new ObjectIndexEntry(ids: [1, 2], uuid: 'u-1', values: ['slug' => 's', 'uri' => null, 'deleted_at' => null]);

        self::assertSame([1, 2], $entry->ids);
        self::assertSame('u-1', $entry->uuid);
        self::assertSame(['slug' => 's', 'uri' => null, 'deleted_at' => null], $entry->values);
    }

    public function testAProbeCarriesTheIdentifierAndItsScope(): void
    {
        $probe = new ObjectIndexProbe(identifier: 'my-slug', includeDeleted: true, registerIdScope: null);

        self::assertSame(['my-slug', true, null], [$probe->identifier, $probe->includeDeleted, $probe->registerIdScope]);
    }
}
