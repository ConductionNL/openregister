<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for SchemaRunPopulation (the batch plumbing shared by the
 * schema migration and revalidation runs) through a host class, plus the
 * Service/Schema and Service/ObjectAction carriers no test named. A second
 * active run for a schema is refused; a batch reads the run's register and
 * schema from its processed offset in id order without RBAC or tenancy and
 * keeps only objects; an empty batch completes the run; saving a batch
 * closes it and keeps the run going, halting fails it; an uncountable
 * population counts as zero; an entry is recorded under its run.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ObjectAction\DeclaredStep;
use OCA\OpenRegister\Service\ObjectAction\StepsFlowIdentity;
use OCA\OpenRegister\Service\Schema\SchemaEntryRollbackRun;
use OCA\OpenRegister\Service\Schema\SchemaObjectMigrationRun;
use OCA\OpenRegister\Service\Schema\SchemaObjectWrite;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaRunBatch;
use OCA\OpenRegister\Service\Schema\SchemaRunPopulation;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SchemaRunPopulationAndCarriersTest extends TestCase
{
    private function host(
        SchemaRunMapperInterface $runs,
        ?ObjectOperationsInterface $objects = null,
        ?SchemaRunEntryMapperInterface $entries = null
    ): object {
        $objects ??= $this->createStub(ObjectOperationsInterface::class);
        $entries ??= $this->createStub(SchemaRunEntryMapperInterface::class);
        $populationRuns = new SchemaPopulationRuns(
            $runs,
            $entries,
            $this->createStub(SchemaMapperInterface::class),
            $objects
        );
        return new class ($runs, $populationRuns, $entries) {
            use SchemaRunPopulation;

            public function __construct(
                private SchemaRunMapperInterface $runMapper,
                private SchemaPopulationRuns $runs,
                private SchemaRunEntryMapperInterface $runEntryMapper
            ) {
            }

            public function call(string $method, mixed ...$args): mixed
            {
                return $this->$method(...$args);
            }
        };
    }

    private function schemaRun(): SchemaRun
    {
        $run = new SchemaRun();
        $run->setId(5);
        $run->setRegisterId(2);
        $run->setSchemaId(9);
        $run->setProcessed(40);
        $run->setState(SchemaRun::STATE_RUNNING);
        return $run;
    }

    public function testASecondActiveRunForASchemaIsRefused(): void
    {
        $active = $this->schemaRun();
        $runs   = $this->createStub(SchemaRunMapperInterface::class);
        $runs->method('findActiveForSchema')->willReturnMap([[9, $active], [8, null]]);
        $host = $this->host($runs);

        $host->assertNoActiveRun(8);
        $this->expectException(SchemaRunConcurrencyException::class);
        $this->expectExceptionMessage('An active run (#5) already exists for schema 9.');
        $host->assertNoActiveRun(9);
    }

    public function testABatchReadsFromTheProcessedOffsetInIdOrderAndKeepsOnlyObjects(): void
    {
        $object  = new ObjectEntity();
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects(self::once())->method('findAll')->with(
            [
                'limit'   => 25,
                'offset'  => 40,
                'sort'    => ['id' => 'ASC'],
                'filters' => ['register' => 2, 'schema' => 9],
            ],
            false,
            false
        )->willReturn(['x' => $object, 'y' => ['not an object']]);
        $runs = $this->createMock(SchemaRunMapperInterface::class);
        $runs->expects(self::never())->method('save');

        $run = $this->schemaRun();
        self::assertSame([$object], $this->host($runs, $objects)->call('nextBatch', $run, 25));
        self::assertSame(SchemaRun::STATE_RUNNING, $run->getState());
    }

    public function testAnEmptyBatchCompletesTheRun(): void
    {
        $objects = $this->createStub(ObjectOperationsInterface::class);
        $objects->method('findAll')->willReturn([]);
        $run  = $this->schemaRun();
        $runs = $this->createMock(SchemaRunMapperInterface::class);
        $runs->expects(self::once())->method('save')->with($run);

        self::assertSame([], $this->host($runs, $objects)->call('nextBatch', $run, 25));
        self::assertSame(SchemaRun::STATE_COMPLETED, $run->getState());
    }

    public function testSavingABatchKeepsTheRunGoingAndHaltingFailsIt(): void
    {
        $run   = $this->schemaRun();
        $batch = new SchemaRunBatch($run, new Schema(), ['migrated' => 0]);
        $batch->tally('migrated');
        $runs = $this->createMock(SchemaRunMapperInterface::class);
        $runs->expects(self::exactly(2))->method('save')->with($run);
        $host = $this->host($runs);

        self::assertTrue($host->call('saveBatch', $batch));
        self::assertSame(['migrated' => 1], $run->getReport());
        self::assertSame(SchemaRun::STATE_RUNNING, $run->getState());

        self::assertFalse($host->call('haltBatch', $batch));
        self::assertSame(SchemaRun::STATE_FAILED, $run->getState());
    }

    public function testThePopulationIsCountedForTheTableAndZeroWhenCountingFails(): void
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects(self::once())->method('count')
            ->with(['filters' => ['register' => 2, 'schema' => 9]])->willReturn(120);
        $runs = $this->createStub(SchemaRunMapperInterface::class);
        self::assertSame(120, $this->host($runs, $objects)->call('countPopulation', 9, 2));

        $failing = $this->createStub(ObjectOperationsInterface::class);
        $failing->method('count')->willThrowException(new RuntimeException('no table'));
        self::assertSame(0, $this->host($runs, $failing)->call('countPopulation', 9, 2));
    }

    public function testAnEntryIsRecordedUnderItsRun(): void
    {
        $entries = $this->createMock(SchemaRunEntryMapperInterface::class);
        $entries->expects(self::once())->method('createFromArray')
            ->with(['runId' => 5, 'objectUuid' => 'o-1', 'outcome' => 'migrated']);
        $runs = $this->createStub(SchemaRunMapperInterface::class);
        $this->host($runs, null, $entries)->call('recordEntry', $this->schemaRun(), ['objectUuid' => 'o-1', 'outcome' => 'migrated']);
    }

    public function testSchemaAndActionCarriersKeepTheirParts(): void
    {
        $write = new SchemaObjectWrite(['title' => 'A'], null);
        self::assertSame([['title' => 'A'], null], [$write->data, $write->uuid]);

        $migration = new SchemaObjectMigrationRun();
        self::assertSame([null, null], [$migration->batch, $migration->object]);
        $rollback = new SchemaEntryRollbackRun();
        self::assertSame([null, null, null], [$rollback->batch, $rollback->entry, $rollback->tally]);

        $identity = new StepsFlowIdentity('approve', 'zaak');
        self::assertSame(['approve', 'zaak'], [$identity->name, $identity->schemaSlug]);

        $step = new DeclaredStep('notify', 2, ['type' => 'mail']);
        self::assertSame(['notify', 2, ['type' => 'mail']], [$step->key, $step->position, $step->step]);
    }
}
