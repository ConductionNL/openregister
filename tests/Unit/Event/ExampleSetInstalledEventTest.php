<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ExampleSetInstalledEvent directly: the set, the apps it brought (asked
 * strictly by name) and whether the install completed.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Event\ExampleSetInstalledEvent;
use PHPUnit\Framework\TestCase;

class ExampleSetInstalledEventTest extends TestCase
{
    public function testCarriesSetAppsAndOutcome(): void
    {
        $event = new ExampleSetInstalledEvent('zuiddrecht', ['dossiq', 'portaliq'], true);

        $this->assertSame('zuiddrecht', $event->getSet());
        $this->assertSame(['dossiq', 'portaliq'], $event->getApps());
        $this->assertTrue($event->isComplete());
    }

    public function testBroughtAsksByExactName(): void
    {
        $event = new ExampleSetInstalledEvent('kvk', ['dossiq'], false);

        $this->assertTrue($event->brought('dossiq'));
        $this->assertFalse($event->brought('Dossiq'));
        $this->assertFalse($event->brought('pipelinq'));
        $this->assertFalse($event->isComplete());
    }
}
