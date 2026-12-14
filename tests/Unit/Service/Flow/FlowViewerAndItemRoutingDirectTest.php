<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for flow methods no test called before:
 * FlowRunAuthorization::viewer (nobody without access or a session, no
 * filter for an administrator, the caller with their groups and the update
 * right otherwise, nobody when access cannot be read) and FlowItemPlacement's
 * itemsForTransition and itemsForOutput (items from every input place in
 * order; routed items reach only their own node, a join's place included,
 * and lose their routing tag).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowItemPlacement;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FlowViewerAndItemRoutingDirectTest extends TestCase
{
    private function access(?IUser $user, bool $admin = false, bool $mayUpdate = false): FlowAccess
    {
        $access = $this->createMock(FlowAccess::class);
        $access->method('currentUser')->willReturn($user);
        $access->method('callerIsAdmin')->willReturn($admin);
        $access->method('groupIdsOf')->willReturn(['team-a', 'team-b']);
        $access->method('may')->willReturnCallback(
            static fn (IUser $who, string $action): bool => $mayUpdate === true && $action === 'flow.update'
        );
        return $access;
    }

    private function user(string $uid): IUser
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn($uid);
        return $user;
    }

    private static function assertNobody(?FlowViewer $viewer): void
    {
        self::assertInstanceOf(FlowViewer::class, $viewer);
        self::assertSame('', $viewer->uid);
        self::assertSame([], $viewer->groupIds);
        self::assertFalse($viewer->seesUnowned);
    }

    public function testWithoutAccessOrASessionTheViewerIsNobody(): void
    {
        self::assertNobody((new FlowRunAuthorization())->viewer());
        self::assertNobody((new FlowRunAuthorization($this->access(null)))->viewer());
        self::assertNobody((new FlowRunAuthorization($this->access(null, admin: true)))->viewer(), 'no session is never everything');
    }

    public function testAnAdministratorSeesEveryFlow(): void
    {
        self::assertNull((new FlowRunAuthorization($this->access($this->user('admin'), admin: true)))->viewer());
    }

    public function testAUserSeesWithTheirGroupsAndUpdateRight(): void
    {
        $plain = (new FlowRunAuthorization($this->access($this->user('ines'))))->viewer();
        self::assertSame('ines', $plain->uid);
        self::assertSame(['team-a', 'team-b'], $plain->groupIds);
        self::assertFalse($plain->seesUnowned);

        self::assertTrue((new FlowRunAuthorization($this->access($this->user('ines'), mayUpdate: true)))->viewer()->seesUnowned);
    }

    public function testAccessThatCannotBeReadIsNobody(): void
    {
        $access = $this->createMock(FlowAccess::class);
        $access->method('currentUser')->willReturn($this->user('ines'));
        $access->method('callerIsAdmin')->willThrowException(new RuntimeException('no group backend'));

        self::assertNobody((new FlowRunAuthorization($access))->viewer());
    }

    public function testATransitionTakesTheItemsOfEveryInputPlaceInOrder(): void
    {
        $transition = new class {
            /**
             * @return array<int, string>
             */
            public function getFroms(): array
            {
                return ['b', 'a', 'empty'];
            }
        };
        $places = ['a' => [['json' => ['n' => 1]]], 'b' => [['json' => ['n' => 2]], ['json' => ['n' => 3]]], 'other' => [['json' => []]]];

        self::assertSame(
            [['json' => ['n' => 2]], ['json' => ['n' => 3]], ['json' => ['n' => 1]]],
            (new FlowItemPlacement())->itemsForTransition($transition, $places)
        );
    }

    public function testRoutedItemsReachOnlyTheirOwnNodeWithoutTheirTag(): void
    {
        $items = [
            ['json' => ['n' => 1], 'output' => 'approve'],
            ['json' => ['n' => 2], 'output' => 'reject'],
            ['json' => ['n' => 3]],
            ['json' => ['n' => 4], 'output' => ''],
        ];
        $placement = new FlowItemPlacement();

        self::assertSame(
            [['json' => ['n' => 1]], ['json' => ['n' => 3]], ['json' => ['n' => 4]]],
            $placement->itemsForOutput($items, 'approve')
        );
        self::assertSame(
            [['json' => ['n' => 2]], ['json' => ['n' => 3]], ['json' => ['n' => 4]]],
            $placement->itemsForOutput($items, 'reject#edge-7'),
            'a join place is named after its node'
        );
        self::assertSame([], $placement->itemsForOutput([], 'approve'));
    }
}
