<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the flow engine's run, query and value carriers that were
 * only reached through the engine, the nodes and the timer service building
 * them: each keeps exactly what it is given, and an optional field keeps its
 * null.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\FlowExitChoice;
use OCA\OpenRegister\Service\Flow\FlowHopAdvance;
use OCA\OpenRegister\Service\Flow\FlowNodeExits;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunMarkingRemap;
use OCA\OpenRegister\Service\Flow\FlowTokenWithdrawal;
use OCA\OpenRegister\Service\Flow\LoweredFlow;
use OCA\OpenRegister\Service\Flow\Nodes\LockAttempt;
use OCA\OpenRegister\Service\Flow\Nodes\LockHold;
use OCA\OpenRegister\Service\Flow\Nodes\LockStepRun;
use OCA\OpenRegister\Service\Flow\Nodes\NodeFormField;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadQuery;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun;
use OCA\OpenRegister\Service\Flow\Nodes\TableConfigCheck;
use OCA\OpenRegister\Service\Flow\Nodes\UnlockActor;
use OCA\OpenRegister\Service\Flow\RunAttributionQuery;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRoll;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerExtension;
use OCA\OpenRegister\Service\Flow\Timer\TimerExtensionGrant;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use stdClass;

class FlowCarriersDirectTest extends TestCase
{
    private function resume(string $nodeId): FlowNodeResumeState
    {
        return new FlowNodeResumeState(new FlowResumeState([$nodeId => ['step' => 2]]), $nodeId);
    }

    private function register(string $slug): Register
    {
        $register = new Register();
        $register->setSlug($slug);

        return $register;
    }

    private function schema(string $slug): Schema
    {
        $schema = new Schema();
        $schema->setSlug($slug);

        return $schema;
    }

    public function testALockStepRunKeepsTheStepInputAndTheNodesResumeSlot(): void
    {
        $resume = $this->resume('lock-1');
        $run    = new LockStepRun([['uuid' => 'a']], ['duration' => 60], ['runUuid' => 'r-1'], $resume);

        self::assertSame([['uuid' => 'a']], $run->items);
        self::assertSame(['duration' => 60], $run->config);
        self::assertSame(['runUuid' => 'r-1'], $run->context);
        self::assertSame($resume, $run->resume);
        self::assertSame('lock-1', $run->resume->nodeId());
    }

    public function testALockAttemptKeepsItsDeadlineAndTheObjectItWaitsFor(): void
    {
        $resume   = $this->resume('lock-2');
        $deadline = new DateTime('2026-12-07T10:00:00+00:00');
        $attempt  = new LockAttempt($resume, $deadline, 'obj-uuid');

        self::assertSame($resume, $attempt->resume);
        self::assertSame($deadline, $attempt->deadline);
        self::assertSame('obj-uuid', $attempt->uuid);
    }

    public function testALockHoldKeepsItsOwnerRunProcessAndDuration(): void
    {
        $owner = $this->createMock(IUser::class);
        $hold  = new LockHold($owner, 'run-9', 'flow:intake', 300);

        self::assertSame($owner, $hold->owner);
        self::assertSame('run-9', $hold->runUuid);
        self::assertSame('flow:intake', $hold->process);
        self::assertSame(300, $hold->duration);
    }

    public function testAnUnlockActorKeepsTheRunAndTheUserReleasingTheLock(): void
    {
        $owner = $this->createMock(IUser::class);
        $actor = new UnlockActor('run-10', $owner);

        self::assertSame('run-10', $actor->runUuid);
        self::assertSame($owner, $actor->owner);
    }

    public function testAnObjectReadRunAndQueryKeepTheirRegisterSchemaAndBounds(): void
    {
        $register = $this->register('zaken');
        $schema   = $this->schema('zaak');
        $owner    = $this->createMock(IUser::class);
        $step     = new NodeInvocation([], ['register' => 'zaken'], ['flow' => 'f-1']);

        $run = new ObjectReadRun($step, $owner, $register, $schema);
        self::assertSame($step, $run->step);
        self::assertSame($owner, $run->owner);
        self::assertSame($register, $run->register);
        self::assertSame($schema, $run->schema);

        $query = new ObjectReadQuery($register, $schema, ['status' => 'open'], new ListQuery(limit: 25));
        self::assertSame($register, $query->register);
        self::assertSame($schema, $query->schema);
        self::assertSame(['status' => 'open'], $query->filters);
        self::assertSame(25, $query->page->limit);
    }

    public function testANodeFormFieldKeepsItsKeyLabelTypeAndHelpApart(): void
    {
        $field = new NodeFormField('assignee', 'Assignee', 'user', 'Who picks the task up');

        self::assertSame('assignee', $field->key);
        self::assertSame('Assignee', $field->label);
        self::assertSame('user', $field->type);
        self::assertSame('Who picks the task up', $field->help);
    }

    public function testATableConfigCheckKeepsTheConfigAndTheTableItChecks(): void
    {
        $check = new TableConfigCheck(['hitPolicy' => 'FIRST'], ['rules' => [['out' => 1]]]);

        self::assertSame(['hitPolicy' => 'FIRST'], $check->config);
        self::assertSame(['rules' => [['out' => 1]]], $check->table);
    }

    public function testAMarkingRemapKeepsNodesMappingAndANullSourceGraph(): void
    {
        $remap = new FlowRunMarkingRemap(['n2' => []], null, ['n1' => 'n2']);
        self::assertSame(['n2' => []], $remap->nodes);
        self::assertNull($remap->sourceNodes);
        self::assertSame(['n1' => 'n2'], $remap->mapping);

        $withSource = new FlowRunMarkingRemap([], ['n1' => ['type' => 'start']], []);
        self::assertSame(['n1' => ['type' => 'start']], $withSource->sourceNodes);
    }

    public function testATokenWithdrawalKeepsTheWorkflowSubjectAndPlaces(): void
    {
        $workflow = new stdClass();
        $subject  = new stdClass();
        $withdraw = new FlowTokenWithdrawal($workflow, $subject, ['review', 'approve']);

        self::assertSame($workflow, $withdraw->workflow);
        self::assertSame($subject, $withdraw->subject);
        self::assertSame(['review', 'approve'], $withdraw->places);
    }

    public function testAHopAdvanceKeepsItsThreeItemListsApart(): void
    {
        $hop = new FlowHopAdvance([['a' => 1]], ['p1' => [['a' => 1]]], ['e1' => true]);

        self::assertSame([['a' => 1]], $hop->items);
        self::assertSame(['p1' => [['a' => 1]]], $hop->placeItems);
        self::assertSame(['e1' => true], $hop->taken);
    }

    public function testAnExitChoiceKeepsTheNodesExitsDataAndTags(): void
    {
        $exits  = new FlowNodeExits(['nodes' => []], 'gate-1', ['yes', 'no']);
        $choice = new FlowExitChoice($exits, ['amount' => 10], ['urgent']);

        self::assertSame($exits, $choice->exits);
        self::assertSame('gate-1', $choice->exits->nodeId);
        self::assertSame(['amount' => 10], $choice->data);
        self::assertSame(['urgent'], $choice->tags);
    }

    public function testALoweredFlowKeepsItsNodesAndEdges(): void
    {
        $lowered = new LoweredFlow(['n1' => ['type' => 'start']], [['from' => 'n1', 'to' => 'n2']]);

        self::assertSame(['n1' => ['type' => 'start']], $lowered->nodes);
        self::assertSame([['from' => 'n1', 'to' => 'n2']], $lowered->edges);
    }

    public function testARunAttributionQueryKeepsFlowTriggerAndANullUser(): void
    {
        $system = new RunAttributionQuery('flow-1', null, 'schedule');
        self::assertSame('flow-1', $system->flowId);
        self::assertNull($system->user);
        self::assertSame('schedule', $system->trigger);

        $byUser = new RunAttributionQuery('flow-2', 'henk', 'manual');
        self::assertSame('henk', $byUser->user);
        self::assertSame('manual', $byUser->trigger);
    }

    public function testATimerExtensionGrantKeepsTheExtensionAndTheAct(): void
    {
        $extension = new FlowTimerExtension(5, 'workingDays', 'awaiting advice', 'Awb 4:14');
        $act       = new FlowTimerAct('fatima', new DateTimeImmutable('2026-12-07T09:00:00+00:00'));
        $grant     = new TimerExtensionGrant($extension, $act);

        self::assertSame($extension, $grant->extension);
        self::assertSame($act, $grant->act);
        self::assertSame(5, $grant->extension->amount);
        self::assertSame('fatima', $grant->act->actor);
        self::assertNull($grant->act->when);
    }

    public function testACalendarRollKeepsItsCalendarAndModifier(): void
    {
        $calendar = WorkingCalendar::fromArray(['slug' => 'nl', 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8, 'rules' => []]);
        $roll     = new CalendarRoll($calendar, '+1 day');

        self::assertSame($calendar, $roll->calendar);
        self::assertSame('+1 day', $roll->modifier);
    }
}
