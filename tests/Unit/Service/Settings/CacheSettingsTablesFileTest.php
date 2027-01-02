<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The constant tables of CacheSettingsHandler, moved into cache-settings-tables.json:
 * every table is there, clearing runs in the declared order, and the rates stay floats
 * after the JSON round trip, as the settings screen reads them.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\TestCase;

final class CacheSettingsTablesFileTest extends TestCase
{
    private function tables(): array
    {
        $path = __DIR__ . '/../../../../lib/Service/Settings/cache-settings-tables.json';

        return json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
    }

    public function testEveryTableTheHandlerReadsIsThere(): void
    {
        $this->assertSame(
            ['clearTargets', 'serviceFields', 'nameFields', 'emptyObjectStats', 'untrackedService', 'unavailableStats'],
            array_keys($this->tables())
        );
    }

    public function testClearingAllEmptiesEveryServiceInOrder(): void
    {
        $this->assertSame(['object', 'schema', 'facet', 'distributed', 'names'], $this->tables()['clearTargets']['all']);
    }

    public function testRatesStayFloatsAfterDecoding(): void
    {
        $tables = $this->tables();

        $this->assertSame(0.0, $tables['unavailableStats']['overview']['overallHitRate']);
        $this->assertSame(85.0, $tables['unavailableStats']['performance']['optimalHitRate']);
        $this->assertSame(['name_hit_rate', 0.0], $tables['nameFields']['hit_rate']);
        $this->assertSame(0.0, $tables['emptyObjectStats']['name_hit_rate']);
        $this->assertSame(0, $tables['emptyObjectStats']['entries']);
    }

    public function testEveryUnavailableServiceReportsTheUntrackedCounts(): void
    {
        $tables = $this->tables();

        foreach (['object', 'schema', 'facet'] as $service) {
            $this->assertSame($tables['untrackedService'], $tables['unavailableStats']['services'][$service], $service);
        }
    }
}
