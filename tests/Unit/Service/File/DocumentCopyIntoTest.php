<?php

/**
 * DocumentCopyIntoTest
 *
 * The target of one step of a document-store copy: a parent folder and the shared run state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\DocumentCopyInto;
use OCA\OpenRegister\Service\File\DocumentCopyRun;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentCopyInto::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentCopyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveOutcome::class)]
class DocumentCopyIntoTest extends TestCase
{
    private function copyRun(): DocumentCopyRun
    {
        return new DocumentCopyRun(
            registerId: 3,
            rows: [],
            keepsVersions: false,
            allowWithoutVersions: true,
            outcome: new DocumentMoveOutcome(registerId: 3, name: 'Archive'),
        );
    }

    public function testItHoldsTheParentAndTheRun(): void
    {
        $parent = $this->createMock(Folder::class);
        $run    = $this->copyRun();

        $into = new DocumentCopyInto(parent: $parent, run: $run);

        $this->assertSame($parent, $into->parent);
        $this->assertSame($run, $into->run);
    }

    public function testInMovesToAnotherParentAndKeepsTheSameRun(): void
    {
        $root  = $this->createMock(Folder::class);
        $child = $this->createMock(Folder::class);
        $run   = $this->copyRun();
        $into  = new DocumentCopyInto(parent: $root, run: $run);

        $deeper = $into->in($child);

        $this->assertNotSame($into, $deeper);
        $this->assertSame($child, $deeper->parent);
        $this->assertSame($run, $deeper->run);
        $this->assertSame($root, $into->parent, 'the original target keeps its own parent');
    }

    public function testTheRunIsSharedSoACopyMappedDeeperIsSeenAtTheTop(): void
    {
        $run    = $this->copyRun();
        $into   = new DocumentCopyInto(parent: $this->createMock(Folder::class), run: $run);
        $deeper = $into->in($this->createMock(Folder::class));

        $old = $this->createMock(Folder::class);
        $old->method('getId')->willReturn(5);
        $new = $this->createMock(Folder::class);
        $new->method('getId')->willReturn(50);
        $deeper->run->map([$old, $new], 'folder');

        $this->assertSame([5 => 50], $into->run->moved);
    }
}
