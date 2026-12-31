<?php

/**
 * XwikiPageDraft: a new xWiki page to create keeps the space and title it was built with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\XwikiPageDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * @spec openspec/specs/integration-xwiki/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\XwikiPageDraft::class)]
class XwikiPageDraftTest extends TestCase
{
    public function testItHoldsTheSpaceAndTitleItWasBuiltWith(): void
    {
        $draft = new XwikiPageDraft(space: 'Projects.Alpha', title: 'Kick-off notes');

        $this->assertSame(expected: 'Projects.Alpha', actual: $draft->space);
        $this->assertSame(expected: 'Kick-off notes', actual: $draft->title);
    }

    public function testTwoDraftsDoNotShareTheirValues(): void
    {
        $first  = new XwikiPageDraft(space: 'A', title: 'One');
        $second = new XwikiPageDraft(space: 'B', title: 'Two');

        $this->assertNotSame(expected: $first->space, actual: $second->space);
        $this->assertSame(expected: 'Two', actual: $second->title);
    }

    public function testTheValuesCannotBeChangedAfterwards(): void
    {
        $draft = new XwikiPageDraft(space: 'S', title: 'T');

        $this->assertTrue(condition: (new ReflectionProperty(class: $draft, property: 'space'))->isReadOnly());
        $this->assertTrue(condition: (new ReflectionProperty(class: $draft, property: 'title'))->isReadOnly());

        $this->expectException(exception: \Error::class);
        $draft->title = 'Other';
    }
}
