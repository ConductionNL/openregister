<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Handoff carriers no test named: a target
 * keeps its object, register and schema, a run pairs a plan with its
 * target, and a source restore keeps what the rollback writes back.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Handoff\HandoffPlan;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;
use OCA\OpenRegister\Service\Handoff\HandoffRun;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffSourceRef;
use OCA\OpenRegister\Service\Handoff\HandoffSourceRestore;
use OCA\OpenRegister\Service\Handoff\HandoffTarget;
use PHPUnit\Framework\TestCase;

class HandoffCarriersTest extends TestCase
{
    public function testATargetKeepsItsObjectRegisterAndSchema(): void
    {
        $object   = new ObjectEntity();
        $register = new Register();
        $schema   = new Schema();
        $target   = new HandoffTarget($object, $register, $schema);
        self::assertSame([$object, $register, $schema], [$target->object, $target->register, $target->schema]);
    }

    public function testARunPairsAPlanWithItsTarget(): void
    {
        $request = new HandoffRequest(new HandoffSourceRef('woo', 'verzoek', 'u-1'), 'to-case', false, 'c-1');
        $plan    = new HandoffPlan($request, new ObjectEntity(), new Schema(), ['targetSemanticType' => 'https://schema.org/Case']);
        $target  = new HandoffTarget(new ObjectEntity(), new Register(), new Schema());
        $run     = new HandoffRun($plan, $target);
        self::assertSame($plan, $run->plan);
        self::assertSame($target, $run->target);
        self::assertSame('https://schema.org/Case', $run->plan->kindUri());
    }

    public function testASourceRestoreKeepsTheSnapshotAndItsReferences(): void
    {
        $source  = new ObjectEntity();
        $restore = new HandoffSourceRestore($source, ['status' => 'open'], 'woo', 'verzoek');
        self::assertSame($source, $restore->source);
        self::assertSame(['status' => 'open'], $restore->snapshot);
        self::assertSame(['woo', 'verzoek'], [$restore->registerRef, $restore->schemaRef]);
    }
}
