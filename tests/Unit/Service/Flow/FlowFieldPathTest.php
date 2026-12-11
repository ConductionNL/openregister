<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FlowFieldPath::assign directly: a dotted path builds nested containers, replacing a scalar on the way, and a plain path writes a top-level key.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use PHPUnit\Framework\TestCase;

class FlowFieldPathTest extends TestCase
{
    public function testPlainPathWritesATopLevelKey(): void
    {
        $json = ['title' => 'old', 'keep' => 1];

        FlowFieldPath::assign($json, new FieldAssignment(path: 'title', value: 'new'));

        $this->assertSame(['title' => 'new', 'keep' => 1], $json);
    }

    public function testDottedPathBuildsNestedContainers(): void
    {
        $json = [];

        FlowFieldPath::assign($json, new FieldAssignment(path: 'entry.owner.name', value: 'Ines'));

        $this->assertSame(['entry' => ['owner' => ['name' => 'Ines']]], $json);
        $this->assertArrayNotHasKey('entry.owner.name', $json);
    }

    public function testDottedPathKeepsSiblingsOfAnExistingContainer(): void
    {
        $json = ['entry' => ['id' => 7, 'owner' => ['mail' => 'i@example.org']]];

        FlowFieldPath::assign($json, new FieldAssignment(path: 'entry.owner.name', value: 'Ines'));

        $this->assertSame(['entry' => ['id' => 7, 'owner' => ['mail' => 'i@example.org', 'name' => 'Ines']]], $json);
    }

    public function testScalarOnThePathIsReplacedByAContainer(): void
    {
        $json = ['entry' => 'flat'];

        FlowFieldPath::assign($json, new FieldAssignment(path: 'entry.owner', value: ['a' => 1]));

        $this->assertSame(['entry' => ['owner' => ['a' => 1]]], $json);
    }

    public function testNullValueIsWrittenNotSkipped(): void
    {
        $json = ['a' => ['b' => 'x']];

        FlowFieldPath::assign($json, new FieldAssignment(path: 'a.b', value: null));

        $this->assertArrayHasKey('b', $json['a']);
        $this->assertNull($json['a']['b']);
    }
}
