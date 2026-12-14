<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectConfirmation::reference directly: the e-Depot's reference from the
 * transfer result, empty when it gave none.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Edepot\ObjectConfirmation;
use OCA\OpenRegister\Service\Edepot\TransferContext;
use PHPUnit\Framework\TestCase;

class ObjectConfirmationTest extends TestCase
{
    private function context(): TransferContext
    {
        return new TransferContext(transferUuid: 't-1', packageFormat: 'mdto', transportName: 'sftp', confirmedAt: '2026-12-06T10:00:00Z');
    }

    public function testReferenceComesFromTheResult(): void
    {
        $confirmation = new ObjectConfirmation(new ObjectEntity(), [], ['reference' => 'EDEPOT-42', 'status' => 'ok'], $this->context());

        $this->assertSame('EDEPOT-42', $confirmation->reference());
    }

    public function testNoReferenceIsEmpty(): void
    {
        $this->assertSame('', (new ObjectConfirmation(new ObjectEntity(), null, ['status' => 'ok'], $this->context()))->reference());
    }
}
