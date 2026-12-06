<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Calculation carriers no test named: each
 * keeps what it is given, and a temporal recompute starts unnamed and
 * unchanged with a payload it may rewrite.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\PayloadBuildRun;
use OCA\OpenRegister\Service\Calculation\Reference\ReferenceQuery;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\RecomputeRun;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepTarget;
use OCA\OpenRegister\Service\Calculation\UnresolvedTrialObject;
use PHPUnit\Framework\TestCase;

class CalculationCarriersTest extends TestCase
{
    public function testTrialAndBuildCarriersKeepTheirParts(): void
    {
        $unresolved = new UnresolvedTrialObject('obj-1', 'not found');
        self::assertSame(['obj-1', 'not found'], [$unresolved->objectId, $unresolved->reason]);

        $object = new ObjectEntity();
        $schema = new Schema();
        $build  = new PayloadBuildRun($object, $schema);
        self::assertSame([$object, $schema], [$build->object, $build->schema]);
    }

    public function testReferenceQueryKeepsItsScope(): void
    {
        $query = new ReferenceQuery(['zaak' => 'u-1'], 'zaaktype', 3, null);
        self::assertSame(['zaak' => 'u-1'], $query->payload);
        self::assertSame('zaaktype', $query->schema);
        self::assertSame(3, $query->register);
        self::assertNull($query->organisation);
        self::assertSame('org-1', (new ReferenceQuery([], 'zaaktype', null, 'org-1'))->organisation);
    }

    public function testASweepTargetNamesItsTableAndCalculations(): void
    {
        $register = new Register();
        $schema   = new Schema();
        $target   = new SweepTarget($register, $schema, ['age' => ['expr' => 'years_since']]);
        self::assertSame([$register, $schema], [$target->register, $target->schema]);
        self::assertSame(['age' => ['expr' => 'years_since']], $target->calcs);
    }

    public function testARecomputeStartsUnnamedAndUnchanged(): void
    {
        $object = new ObjectEntity();
        $run    = new RecomputeRun($object, ['age' => 41]);
        self::assertSame($object, $run->object);
        self::assertSame('', $run->name);
        self::assertFalse($run->changed);
        self::assertSame(['age' => 41], $run->payload);

        $run->payload['age'] = 42;
        self::assertSame(['age' => 42], $run->payload);
    }
}
