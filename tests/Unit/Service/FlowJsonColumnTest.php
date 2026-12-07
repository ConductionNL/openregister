<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FlowJsonColumn::decode directly: an array passes, a JSON object or list
 * string decodes, and anything else reads as an empty array.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\FlowJsonColumn;
use PHPUnit\Framework\TestCase;

class FlowJsonColumnTest extends TestCase
{
    public function testArrayPassesThrough(): void
    {
        $this->assertSame(['a' => 1], FlowJsonColumn::decode(['a' => 1]));
    }

    public function testJsonStringDecodes(): void
    {
        $this->assertSame(['places' => ['start']], FlowJsonColumn::decode('{"places":["start"]}'));
        $this->assertSame([1, 2], FlowJsonColumn::decode('[1,2]'));
    }

    public function testEverythingElseIsEmpty(): void
    {
        foreach ([null, '', '{broken', '"text"', '42', 'null', 5, false] as $value) {
            $this->assertSame([], FlowJsonColumn::decode($value), var_export($value, true));
        }
    }
}
