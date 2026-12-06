<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RenderRequest's two named starts directly: a nested render carries only
 * its extend and path, a page render starts at depth 0 with nothing visited;
 * neither carries preloads.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderRequest;
use PHPUnit\Framework\TestCase;

class RenderRequestTest extends TestCase
{
    public function testNestedKeepsExtendAndPathAndEmptiesTheRest(): void
    {
        $path = new RenderPath(depth: 2, visitedIds: ['a', 'b']);

        $request = RenderRequest::nested(['owner', 'case'], $path);

        $this->assertSame(['owner', 'case'], $request->selection->extend);
        $this->assertSame([], $request->selection->filter);
        $this->assertSame([], $request->selection->fields);
        $this->assertSame([], $request->selection->unset);
        $this->assertSame($path, $request->path);
        $this->assertSame([], $request->preloads->registers);
        $this->assertSame([], $request->preloads->schemas);
        $this->assertSame([], $request->preloads->objects);
    }

    public function testNestedAcceptsAStringOrNullExtend(): void
    {
        $path = new RenderPath(depth: 1, visitedIds: []);

        $this->assertSame('owner', RenderRequest::nested('owner', $path)->selection->extend);
        $this->assertNull(RenderRequest::nested(null, $path)->selection->extend);
    }

    public function testPageKeepsTheSelectionAndStartsAtTheTop(): void
    {
        $selection = new RenderSelection(extend: 'all', filter: ['status'], fields: ['title'], unset: ['secret']);

        $request = RenderRequest::page($selection);

        $this->assertSame($selection, $request->selection);
        $this->assertSame(0, $request->path->depth);
        $this->assertSame([], $request->path->visitedIds);
        $this->assertSame([], $request->preloads->objects);
    }
}
