<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * InboundUpdateRun::reject directly: each refused object is kept with the
 * properties it was refused on, in order; nothing is applied by it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registry;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Registry\InboundUpdate;
use OCA\OpenRegister\Service\Registry\InboundUpdateRun;
use OCA\OpenRegister\Service\Registry\RegistryIdentity;
use PHPUnit\Framework\TestCase;

class InboundUpdateRunTest extends TestCase
{
    public function testRejectRecordsObjectAndProperties(): void
    {
        $run = new InboundUpdateRun(new InboundUpdate(new RegistryIdentity('brp', '999990019'), ['naam' => 'Jansen'], 'evt-1'));

        $run->reject('o-1', ['naam']);
        $run->reject('o-2', ['naam', 'adres']);

        $this->assertSame(
            [['objectUuid' => 'o-1', 'properties' => ['naam']], ['objectUuid' => 'o-2', 'properties' => ['naam', 'adres']]],
            $run->rejected
        );
        $this->assertSame([], $run->applied);
        $this->assertSame('evt-1', $run->update->eventReference);
    }
}
