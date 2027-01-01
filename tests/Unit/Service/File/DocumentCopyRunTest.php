<?php

/**
 * DocumentCopyRunTest
 *
 * The state one document-store copy carries: the old-to-new id map, the kind of each copied node,
 * the copied pairs, and the version key format.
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

use OCA\OpenRegister\Service\File\DocumentCopyRun;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCP\Files\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\File\DocumentCopyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentMoveOutcome::class)]
class DocumentCopyRunTest extends TestCase
{
    private function newRun(): DocumentCopyRun
    {
        return new DocumentCopyRun(
            registerId: 7,
            rows: [['id' => 1]],
            keepsVersions: true,
            allowWithoutVersions: false,
            outcome: new DocumentMoveOutcome(registerId: 7, name: 'Cases'),
        );
    }

    private function node(int $id): Node
    {
        $node = $this->createMock(Node::class);
        $node->method('getId')->willReturn($id);
        return $node;
    }

    public function testANewRunHasCopiedNothingAndKeepsItsSettings(): void
    {
        $run = $this->newRun();

        $this->assertSame(7, $run->registerId);
        $this->assertSame([['id' => 1]], $run->rows);
        $this->assertTrue($run->keepsVersions);
        $this->assertFalse($run->allowWithoutVersions);
        $this->assertSame('Cases', $run->outcome->name);
        $this->assertSame([], $run->moved);
        $this->assertSame([], $run->kinds);
        $this->assertSame([], $run->pairs);
        $this->assertSame([], $run->withoutVersions);
    }

    public function testMapRecordsTheNewIdTheKindAndThePair(): void
    {
        $run = $this->newRun();
        $old = $this->node(10);
        $new = $this->node(20);

        $run->map([$old, $new], 'file');

        $this->assertSame([10 => 20], $run->moved);
        $this->assertSame([10 => 'file'], $run->kinds);
        $this->assertSame([[$old, $new]], $run->pairs);
    }

    public function testMapKeepsEveryCopyInOrder(): void
    {
        $run = $this->newRun();
        $folderOld = $this->node(1);
        $folderNew = $this->node(101);
        $fileOld   = $this->node(2);
        $fileNew   = $this->node(102);

        $run->map([$folderOld, $folderNew], 'folder');
        $run->map([$fileOld, $fileNew], 'file');

        $this->assertSame([1 => 101, 2 => 102], $run->moved);
        $this->assertSame([1 => 'folder', 2 => 'file'], $run->kinds);
        $this->assertSame([[$folderOld, $folderNew], [$fileOld, $fileNew]], $run->pairs);
    }

    public function testKeyJoinsKindOldIdAndTime(): void
    {
        $this->assertSame('version:42:1700000000', DocumentCopyRun::key('version', 42, 1700000000));
    }

    public function testKeyWithoutTimeUsesZero(): void
    {
        $this->assertSame('file:42:0', DocumentCopyRun::key('file', 42));
        $this->assertSame('file:42:0', DocumentCopyRun::key('file', 42, null));
    }
}
