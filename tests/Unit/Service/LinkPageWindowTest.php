<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LinkPageWindow directly: the next cursor is offset + limit only while more remains.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\LinkPageWindow;
use PHPUnit\Framework\TestCase;

class LinkPageWindowTest extends TestCase
{
    public function testNextCursorIsOffsetPlusLimitWhileMoreRemains(): void
    {
        $window = new LinkPageWindow(offset: 40, limit: 20);

        $this->assertSame(60, $window->nextCursor(hasMore: true));
    }

    public function testNoNextCursorOnTheLastPage(): void
    {
        $this->assertNull((new LinkPageWindow(offset: 40, limit: 20))->nextCursor(hasMore: false));
    }

    public function testFirstPageCursorIsTheLimit(): void
    {
        $window = new LinkPageWindow(offset: 0, limit: 25);

        $this->assertSame(25, $window->nextCursor(hasMore: true));
        $this->assertSame(0, $window->offset);
        $this->assertSame(25, $window->limit);
    }
}
