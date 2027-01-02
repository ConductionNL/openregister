<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of DeletionIntegrity::analyse and ::apply, which no test
 * called by name: both hand the object, analysis and origin to the
 * referential-integrity service unchanged and return its answer as is;
 * neither opens a transaction (atomically() is the only one that does).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class DeletionIntegrityDirectTest extends TestCase
{
    public function testAnalyseAndApplyDelegateUnchanged(): void
    {
        $object   = new ObjectEntity();
        $analysis = new DeletionAnalysis(deletable: false, blockers: [['uuid' => 'b-1']]);
        $origin   = new CascadeDeleteOrigin('jan', new \OCA\OpenRegister\Service\Object\CascadeRoot('api', 'zaak'));
        $integrity = $this->createMock(ReferentialIntegrityService::class);
        $integrity->expects($this->once())->method('canDelete')->with($this->identicalTo($object))->willReturn($analysis);
        $integrity->expects($this->once())->method('applyDeletionActions')
            ->with($this->identicalTo($analysis), $this->identicalTo($origin))
            ->willReturn(['deleted' => ['c-1'], 'nullified' => []]);
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->never())->method('beginTransaction');
        $deletion = new DeletionIntegrity($integrity, $db);

        $this->assertSame($analysis, $deletion->analyse($object));
        $this->assertSame(['deleted' => ['c-1'], 'nullified' => []], $deletion->apply($analysis, $origin));
    }
}
