<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the job and command carriers no test named:
 * RecordsItsRuns (the marker the operations console observes by: both
 * recorded job bases carry it and it asks for nothing), TenantPurgeStores,
 * PruneRetiredSchemasPass and FieldEncryptionPass (counters start at zero,
 * no column until one is set).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\RecordedQueuedJob;
use OCA\OpenRegister\BackgroundJob\RecordedTimedJob;
use OCA\OpenRegister\BackgroundJob\RecordsItsRuns;
use OCA\OpenRegister\BackgroundJob\Support\TenantPurgeStores;
use OCA\OpenRegister\Command\FieldEncryptionPass;
use OCA\OpenRegister\Command\MagicTableRun;
use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Command\PruneRetiredSchemasPass;
use OCA\OpenRegister\Command\PruneRetiredSchemasRun;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\TenantUsageMapperInterface;
use OCA\OpenRegister\Service\SchemaTeardownOverride;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RunMarkerAndPassCarriersTest extends TestCase
{
    public function testBothRecordedJobBasesCarryTheMarker(): void
    {
        self::assertTrue(is_subclass_of(RecordedQueuedJob::class, RecordsItsRuns::class));
        self::assertTrue(is_subclass_of(RecordedTimedJob::class, RecordsItsRuns::class));
    }

    public function testTheMarkerAsksForNothing(): void
    {
        $marker = new ReflectionClass(RecordsItsRuns::class);

        self::assertTrue($marker->isInterface());
        self::assertSame([], $marker->getMethods());
        self::assertSame([], $marker->getConstants());
    }

    public function testTenantPurgeStoresKeepsBothMappers(): void
    {
        $organisations = $this->createMock(OrganisationMapperInterface::class);
        $usage         = $this->createMock(TenantUsageMapperInterface::class);

        $stores = new TenantPurgeStores($organisations, $usage);

        self::assertSame($organisations, $stores->organisationMapper);
        self::assertSame($usage, $stores->tenantUsageMapper);
    }

    public function testPruneRetiredSchemasPassKeepsItsRunAndOutput(): void
    {
        $run    = new PruneRetiredSchemasRun('integriq', true, false, new SchemaTeardownOverride());
        $output = $this->createMock(OutputInterface::class);

        $pass = new PruneRetiredSchemasPass($run, $output);

        self::assertSame($run, $pass->run);
        self::assertSame($output, $pass->output);
    }

    public function testFieldEncryptionPassStartsEmpty(): void
    {
        $target = new MagicTableTarget(new Register(), new Schema(), 'oc_openregister_table_1_2');
        $run    = new MagicTableRun($this->createMock(InputInterface::class), $this->createMock(OutputInterface::class));

        $pass = new FieldEncryptionPass($target, $run);

        self::assertSame($target, $pass->target);
        self::assertSame($run, $pass->run);
        self::assertSame(['', 0, 0, 0], [$pass->column, $pass->scanned, $pass->encrypted, $pass->failed]);
    }
}//end class
