<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for RenderPageMemo, the page memo of RenderObject that no test
 * named: a fresh memo holds no page (every page-only cache null, the file
 * caches empty), RenderObject builds it lazily and keeps one per page, and a
 * page render drops it afterwards so the next render starts from an empty one.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\PageRender;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderPageMemo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Object\RenderPageMemo::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PageRender::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRequest::class)]
class RenderPageMemoTest extends TestCase
{
    public function testAFreshMemoHoldsNoPage(): void
    {
        $memo = new RenderPageMemo();

        $this->assertNull($memo->batchFileIds);
        $this->assertSame([], $memo->fileObjects);
        $this->assertSame([], $memo->fileTags);
        $this->assertSame([], $memo->ownFileIds);
        $this->assertNull($memo->extendedRenders, 'null means no page render is in progress');
        $this->assertNull($memo->watchCountUuids);
        $this->assertNull($memo->completeness);
        $this->assertNull($memo->unreadUuids);
    }

    public function testAMemoKeepsWhatAPageFillsIn(): void
    {
        $memo = new RenderPageMemo();

        $memo->batchFileIds    = ['u-1' => [7, 8]];
        $memo->fileObjects     = ['7' => ['id' => 7], '8' => null];
        $memo->fileTags        = ['7' => ['contract']];
        $memo->ownFileIds      = ['u-1' => [7]];
        $memo->extendedRenders = [];
        $memo->watchCountUuids = ['u-1', 'u-2'];
        $memo->completeness    = ['u-1' => ['schema' => 3, 'completeness' => ['nl' => 1.0]]];
        $memo->unreadUuids     = ['u-2'];

        $this->assertSame(['u-1' => [7, 8]], $memo->batchFileIds);
        $this->assertSame(['7' => ['id' => 7], '8' => null], $memo->fileObjects);
        $this->assertSame(['7' => ['contract']], $memo->fileTags);
        $this->assertSame(['u-1' => [7]], $memo->ownFileIds);
        $this->assertSame([], $memo->extendedRenders, 'an empty array marks a page render in progress');
        $this->assertSame(['u-1', 'u-2'], $memo->watchCountUuids);
        $this->assertSame(3, $memo->completeness['u-1']['schema']);
        $this->assertSame(['u-2'], $memo->unreadUuids);
    }

    public function testRenderObjectBuildsOneMemoLazilyAndKeepsIt(): void
    {
        $render = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
        $slot   = new ReflectionProperty(RenderObject::class, 'pageMemo');
        $memo   = new ReflectionMethod(RenderObject::class, 'memo');

        $this->assertNull($slot->getValue($render), 'no memo before the first read');

        $first = $memo->invoke($render);
        $this->assertInstanceOf(RenderPageMemo::class, $first);
        $this->assertSame($first, $memo->invoke($render), 'the same memo for the rest of the page');
        $this->assertSame($first, $slot->getValue($render));
    }

    public function testAPageRenderDropsItsMemoAfterwards(): void
    {
        $render = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
        $memo   = new ReflectionMethod(RenderObject::class, 'memo');
        $page   = new ReflectionMethod(RenderObject::class, 'renderPage');

        $before = $memo->invoke($render);
        $before->fileObjects = ['7' => ['id' => 7]];
        $before->fileTags    = ['7' => ['contract']];

        $this->assertSame([], $page->invoke($render, new PageRender(), []));

        $this->assertNull((new ReflectionProperty(RenderObject::class, 'pageMemo'))->getValue($render));

        $after = $memo->invoke($render);
        $this->assertNotSame($before, $after, 'the next render starts from a new memo');
        $this->assertSame([], $after->fileObjects);
        $this->assertSame([], $after->fileTags);
        $this->assertNull($after->extendedRenders, 'no page render is in progress any more');
        $this->assertNull($after->unreadUuids);
    }
}
