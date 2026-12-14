<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DeclaredTrigger directly: a string trigger names an app event, an object
 * trigger keeps its spec, its type and its event, and anything else is an
 * empty trigger.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\DeclaredTrigger;
use PHPUnit\Framework\TestCase;

class DeclaredTriggerTest extends TestCase
{
    public function testStringTriggerIsAnAppEvent(): void
    {
        $trigger = new DeclaredTrigger('dossiq.case.assigned');

        $this->assertSame('dossiq.case.assigned', $trigger->appEvent);
        $this->assertNull($trigger->spec);
        $this->assertSame('', $trigger->type);
    }

    public function testObjectTriggerKeepsSpecTypeAndEvent(): void
    {
        $spec    = ['type' => 'deadline', 'event' => 'case.due', 'field' => 'dueDate'];
        $trigger = new DeclaredTrigger($spec);

        $this->assertSame($spec, $trigger->spec);
        $this->assertSame('deadline', $trigger->type);
        $this->assertSame('case.due', $trigger->appEvent);
    }

    public function testObjectTriggerWithoutTypeOrEvent(): void
    {
        $trigger = new DeclaredTrigger(['field' => 'status']);

        $this->assertSame('', $trigger->type);
        $this->assertNull($trigger->appEvent);
        $this->assertSame(['field' => 'status'], $trigger->spec);
    }

    public function testAnythingElseIsAnEmptyTrigger(): void
    {
        foreach ([null, 42, true] as $value) {
            $trigger = new DeclaredTrigger($value);
            $this->assertNull($trigger->spec);
            $this->assertNull($trigger->appEvent);
            $this->assertSame('', $trigger->type);
        }
    }
}
