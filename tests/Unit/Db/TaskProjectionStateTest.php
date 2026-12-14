<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TaskProjectionState directly: its column types and its JSON shape, the
 * render time as an ISO 8601 string.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\TaskProjectionState;
use PHPUnit\Framework\TestCase;

class TaskProjectionStateTest extends TestCase
{
    public function testFieldTypes(): void
    {
        $types = (new TaskProjectionState())->getFieldTypes();

        $this->assertSame('string', $types['taskUuid']);
        $this->assertSame('string', $types['surface']);
        $this->assertSame('string', $types['assignee']);
        $this->assertSame('integer', $types['calendarId']);
        $this->assertSame('string', $types['objectUri']);
        $this->assertSame('string', $types['renderedHash']);
        $this->assertSame('datetime', $types['renderedAt']);
    }

    public function testJsonSerialisesEveryField(): void
    {
        $state = new TaskProjectionState();
        $state->setTaskUuid('t-1');
        $state->setSurface(TaskProjectionState::SURFACE_CALDAV);
        $state->setAssignee('ines');
        $state->setCalendarId(4);
        $state->setObjectUri('t-1.ics');
        $state->setRenderedHash('abc');
        $state->setRenderedAt(new DateTime('2026-12-06T10:00:00+00:00'));

        $json = $state->jsonSerialize();

        $this->assertSame('caldav', $json['surface']);
        $this->assertSame('t-1', $json['taskUuid']);
        $this->assertSame('ines', $json['assignee']);
        $this->assertSame(4, $json['calendarId']);
        $this->assertSame('t-1.ics', $json['objectUri']);
        $this->assertSame('abc', $json['renderedHash']);
        $this->assertSame('2026-12-06T10:00:00+00:00', $json['renderedAt']);
    }

    public function testUnsetRenderTimeSerialisesAsNull(): void
    {
        $this->assertNull((new TaskProjectionState())->jsonSerialize()['renderedAt']);
    }
}
