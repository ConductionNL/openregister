<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for eleven more run and value carriers that were only reached
 * through the services building them: each keeps what it is given, the
 * mutable ones start empty and take what a step writes, and the ones that
 * derive something in their constructor (a flow-run migration's starting
 * version, a SIP package's empty contents) derive it from their input.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskProjectionState;
use OCA\OpenRegister\Service\Edepot\SipPackageRun;
use OCA\OpenRegister\Service\Edepot\SipPart;
use OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun;
use OCA\OpenRegister\Service\ExampleSet\DeckColumn;
use OCA\OpenRegister\Service\ExampleSet\DeckTitled;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun;
use OCA\OpenRegister\Service\ExampleSet\FileAttachRun;
use OCA\OpenRegister\Service\ExampleSet\RecordLedger;
use OCA\OpenRegister\Service\ExampleSet\RowInstallRun;
use OCA\OpenRegister\Service\ExampleSet\RowInstallStep;
use OCA\OpenRegister\Service\Flow\FlowRunMigration;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationRun;
use OCA\OpenRegister\Service\Query\RelatedRowApplyRun;
use OCA\OpenRegister\Service\Task\TaskProjectionRun;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

class RunCarriersThirdDirectTest extends TestCase
{
    public function testAnExampleSetRemovalKeepsItsSetAndRecordAndStartsWithAnEmptyReportAndNoAccounts(): void
    {
        $run = new ExampleSetRemovalRun('zuiddrecht', ['objects' => ['uuid-1']]);

        self::assertSame('zuiddrecht', $run->set);
        self::assertSame(['objects' => ['uuid-1']], $run->record);
        self::assertSame([[], []], [$run->report, $run->accounts]);

        $run->report['removed'] = 1;
        $run->accounts[]        = 'lars';
        $run->record            = [];

        self::assertSame(['removed' => 1], $run->report);
        self::assertSame(['lars'], $run->accounts);
        self::assertSame([], $run->record);
    }

    public function testADeckTitleKeepsItsParentAndTitleWhetherTheParentIsAnIdOrAKey(): void
    {
        $byId  = new DeckTitled(12, 'Intake');
        $byKey = new DeckTitled('board-zaken', 'Afgerond');

        self::assertSame([12, 'Intake'], [$byId->parent, $byId->title]);
        self::assertSame(['board-zaken', 'Afgerond'], [$byKey->parent, $byKey->title]);
    }

    public function testADeckColumnKeepsItsTableAndColumn(): void
    {
        $column = new DeckColumn('deck_stacks', 'board_id');

        self::assertSame(['deck_stacks', 'board_id'], [$column->table, $column->column]);
    }

    public function testARelatedRowApplyKeepsItsQueryRegisterScopeAndEngineAndStartsWithNothingApplied(): void
    {
        $qb       = $this->createMock(IQueryBuilder::class);
        $register = new Register();
        $scope    = static fn (string $alias): string => $alias.'.organisation';
        $run      = new RelatedRowApplyRun($qb, $register, $scope, 'postgres');

        self::assertSame($qb, $run->qb);
        self::assertSame($register, $run->register);
        self::assertSame($scope, $run->organisationScopeFor);
        self::assertSame('postgres', $run->engine);
        self::assertSame(0, $run->applied);

        $run->applied += 2;
        self::assertSame(2, $run->applied);
    }

    public function testARowInstallStepKeepsItsRunAndRow(): void
    {
        $report = [];
        $record = [];
        $run    = new RowInstallRun(['schema' => 'melding'], [], false, new RecordLedger($report, $record));
        $step   = new RowInstallStep($run, ['@id' => 'melding-1', 'title' => 'Losse stoeptegel']);

        self::assertSame($run, $step->run);
        self::assertSame(['@id' => 'melding-1', 'title' => 'Losse stoeptegel'], $step->row);
    }

    public function testAFileAttachKeepsItsFolderAndObject(): void
    {
        $run = new FileAttachRun('/examples/zuiddrecht/files', 'object-uuid');

        self::assertSame(['/examples/zuiddrecht/files', 'object-uuid'], [$run->dir, $run->objectId]);
    }

    public function testACastOrganisationsRunKeepsItsFileAndAccounts(): void
    {
        $run = new CastOrganisationsRun('cast/organisations.json', ['lars' => 'Lars de Koning']);

        self::assertSame('cast/organisations.json', $run->file);
        self::assertSame(['lars' => 'Lars de Koning'], $run->accounts);
    }

    public function testATaskProjectionKeepsItsTaskPreviousAssigneeAndStoreCheckAndStartsWithoutState(): void
    {
        $task = new Task();
        $run  = new TaskProjectionRun($task, 'fatima', true);

        self::assertSame($task, $run->task);
        self::assertSame('fatima', $run->previousAssignee);
        self::assertTrue($run->verifyStore);
        self::assertNull($run->state);

        $state      = new TaskProjectionState();
        $run->state = $state;
        self::assertSame($state, $run->state);

        $fresh = new TaskProjectionRun($task, null, false);
        self::assertNull($fresh->previousAssignee);
        self::assertFalse($fresh->verifyStore);
    }

    public function testAFlowRunMigrationStartsFromTheVersionTheRunIsOn(): void
    {
        $flowRun = new FlowRun();
        $flowRun->setFlowVersion(3);
        $migration = new FlowRunMigration('run-uuid', 4, 'new approval step', 'admin');
        $run       = new FlowRunMigrationRun($flowRun, $migration);

        self::assertSame($flowRun, $run->run);
        self::assertSame($migration, $run->migration);
        self::assertSame(3, $run->from);

        $flowRun->setFlowVersion(4);
        self::assertSame(3, $run->from);
    }

    public function testAFlowRunMigrationOfARunWithoutAVersionStartsFromNoVersion(): void
    {
        $run = new FlowRunMigrationRun(new FlowRun(), new FlowRunMigration('run-uuid', 1, 'first version', 'admin'));

        self::assertNull($run->from);
    }

    public function testASipPackageKeepsItsPartAndObjectsAndStartsWithFreshEmptyContents(): void
    {
        $part    = new SipPart('transfer-1', 1, 2, 'mdto');
        $objects = [['uuid' => 'object-1', 'files' => []]];
        $run     = new SipPackageRun($part, $objects);
        $other   = new SipPackageRun($part, $objects);

        self::assertSame($part, $run->part);
        self::assertSame($objects, $run->objectsWithFiles);
        self::assertSame([], $run->contents->metadataFiles());
        self::assertSame(['sip-manifest.json'], array_column($run->contents->entries(), 'path'));
        self::assertNotSame($run->contents, $other->contents);

        $run->contents->addDocument('metadata/object-1.xml', '<x/>');
        self::assertSame(['metadata/object-1.xml', 'sip-manifest.json'], array_column($run->contents->entries(), 'path'));
        self::assertSame(['sip-manifest.json'], array_column($other->contents->entries(), 'path'));
    }
}
