<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One merge's working state: the pair it was handed, its options with defaults, and an empty report to fill.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\MergeRun;
use PHPUnit\Framework\TestCase;

final class MergeRunTest extends TestCase
{
    public function testItUnpacksThePairItIsHanded(): void
    {
        $source   = new ObjectEntity();
        $target   = new ObjectEntity();
        $register = new Register();
        $schema   = new Schema();

        $run = new MergeRun(['source' => $source, 'target' => $target, 'register' => $register, 'schema' => $schema], []);

        self::assertSame($source, $run->source);
        self::assertSame($target, $run->target);
        self::assertSame($register, $run->register);
        self::assertSame($schema, $run->schema);
    }

    public function testAnOptionGivenWinsAndAnAbsentOneFallsBackToTheDefault(): void
    {
        $run = $this->mergeRun(['fileAction' => 'delete', 'relationAction' => null]);

        self::assertSame('delete', $run->option('fileAction', 'transfer'));
        self::assertSame('transfer', $run->option('missing', 'transfer'));
        self::assertSame('drop', $run->option('relationAction', 'drop'), 'a null option reads as absent');
    }

    public function testANewRunStartsFromTheEmptyReport(): void
    {
        $run = $this->mergeRun([]);

        self::assertSame(MergeRun::EMPTY_REPORT, $run->report);
        self::assertFalse($run->report['success']);
        self::assertSame(0, array_sum($run->report['statistics']));
    }

    public function testFillingOneRunsReportLeavesTheNextRunEmpty(): void
    {
        $first = $this->mergeRun([]);
        $first->report['success'] = true;
        $first->report['statistics']['filesTransferred'] = 3;

        $second = $this->mergeRun([]);

        self::assertSame(MergeRun::EMPTY_REPORT, $second->report);
    }

    private function mergeRun(array $options): MergeRun
    {
        return new MergeRun(['source' => new ObjectEntity(), 'target' => new ObjectEntity(), 'register' => null, 'schema' => null], $options);
    }
}
