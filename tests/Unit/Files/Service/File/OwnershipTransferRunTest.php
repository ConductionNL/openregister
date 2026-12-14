<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OwnershipTransferRun::isFile directly: true only for the noun file.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\OwnershipTransferRun;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;

class OwnershipTransferRunTest extends TestCase
{
    public function testIsFileOnlyForTheNounFile(): void
    {
        $node = $this->createMock(Node::class);

        $this->assertTrue((new OwnershipTransferRun($node, 'file'))->isFile());
        $this->assertFalse((new OwnershipTransferRun($node, 'folder'))->isFile());
        $this->assertFalse((new OwnershipTransferRun($node, 'File'))->isFile());
    }
}
