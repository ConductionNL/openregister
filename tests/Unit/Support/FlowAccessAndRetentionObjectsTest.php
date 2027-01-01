<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: DelegatedRun (delegation only
 * when a declarer other than the run-as user exists), FlowAccess (current
 * user, action check, admin only for a signed-in admin, group ids as
 * strings), ObjectWriteOptions::option (unknown values fall back to the
 * first allowed), FlowStateStep, SubjectRetentionGate (an archival refusal
 * withholds before a legal hold or an immutability hold) and
 * LinkInvitation::shareType.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActionCheckInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\Flow\DelegatedRun;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowStateHandle;
use OCA\OpenRegister\Service\Flow\Nodes\FlowStateStep;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOptions;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectRetentionGate;
use OCA\OpenRegister\Service\Rbac\LinkInvitation;
use OCA\OpenRegister\Service\Rbac\LinkProtection;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\DelegatedRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowAccess::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOptions::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowStateStep::class)]
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Subject\SubjectRetentionGate::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\LinkInvitation::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateHandle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\LinkProtection::class)]
final class FlowAccessAndRetentionObjectsTest extends TestCase {

	public function testARunDelegatesOnlyToSomeoneElse(): void {
		$this->assertTrue((new DelegatedRun('f-1', 'object.created', 'jan', 'flowbot'))->delegates());
		$this->assertFalse((new DelegatedRun('f-1', 'object.created', 'jan', 'jan'))->delegates());
		$this->assertFalse((new DelegatedRun('f-1', 'object.created', null, 'flowbot'))->delegates());
		$this->assertSame(
			['flow' => 'f-1', 'trigger' => 'cron', 'declaredBy' => null, 'runAs' => 'flowbot'],
			(new DelegatedRun('f-1', 'cron', null, 'flowbot'))->logContext()
		);
	}

	private function flowAccess(?IUser $user, ?IGroupManager $groups=null, ?ActionCheckInterface $actions=null): FlowAccess {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new FlowAccess(
			$session,
			($groups ?? $this->createMock(IGroupManager::class)),
			($actions ?? $this->createMock(ActionCheckInterface::class))
		);
	}

	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	public function testOnlyASignedInAdminIsAnAdmin(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');

		$this->assertFalse($this->flowAccess(null, $groups)->callerIsAdmin());
		$this->assertFalse($this->flowAccess($this->user('jan'), $groups)->callerIsAdmin());
		$this->assertTrue($this->flowAccess($this->user('admin'), $groups)->callerIsAdmin());
		$this->assertNull($this->flowAccess(null)->currentUser());
	}

	public function testActionsAndGroupsComeFromTheCollaborators(): void {
		$jan = $this->user('jan');
		$actions = $this->createMock(ActionCheckInterface::class);
		$actions->method('can')->willReturnCallback(static fn (IUser $user, string $action): bool => $action === 'flow.run');
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['a' => 'staff', 'b' => 42]);
		$access = $this->flowAccess($jan, $groups, $actions);

		$this->assertSame($jan, $access->currentUser());
		$this->assertTrue($access->may($jan, 'flow.run'));
		$this->assertFalse($access->may($jan, 'flow.edit'));
		$this->assertSame(['staff', '42'], $access->groupIdsOf($jan));
	}

	public function testWriteOptionsFallBackToTheFirstAllowedValue(): void {
		$options = new ObjectWriteOptions();

		$this->assertSame('omit', $options->option([], 'onMissing'));
		$this->assertSame('fail', $options->option(['onMissing' => 'fail'], 'onMissing'));
		$this->assertSame('omit', $options->option(['onMissing' => 'FAIL'], 'onMissing'));
		$this->assertSame('error', $options->option(['onNoMatch' => 'ignore'], 'onNoMatch'));
		$this->assertSame('skip', $options->option(['onNoMatch' => 'skip'], 'onNoMatch'));
		$this->assertSame('overwrite', $options->option(['onConflict' => ['fail']], 'onConflict'));
		$this->assertSame('fail', $options->option(['onConflict' => 'fail'], 'onConflict'));
	}

	public function testAStateStepNamesItsSlotsAndHolder(): void {
		$step = new FlowStateStep(new FlowStateHandle(), ['slots' => 'rooms']);
		$this->assertSame('rooms', $step->slotsKey());
		$this->assertSame('jan', $step->holderOf(['holder' => 'jan']));
		$this->assertSame('', $step->holderOf([]));

		$custom = new FlowStateStep(new FlowStateHandle(), ['slots' => 'rooms', 'holder' => 'owner']);
		$this->assertSame('piet', $custom->holderOf(['holder' => 'jan', 'owner' => 'piet']));
	}

	private function gate(?array $refusal, bool $legalHold, ?string $immutable): SubjectRetentionGate {
		$guard = $this->createMock(ArchivalRetentionGuard::class);
		$guard->method('erasureRefusal')->willReturn($refusal);
		$retention = $this->createMock(RetentionServiceInterface::class);
		$retention->method('hasActiveLegalHold')->willReturn($legalHold);
		$retention->method('validateNotImmutable')->willReturn($immutable);
		return new SubjectRetentionGate($retention, $guard);
	}

	public function testAnArchivalRefusalWithholdsFirst(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$refusal = ['uuid' => 'u-1', 'reason' => 'archival-retention'];

		$this->assertSame(['withheld', $refusal], $this->gate($refusal, true, 'immutable')->erasureBlock($object));
	}

	public function testALegalHoldBeatsAnImmutabilityHold(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		$this->assertSame(['held', ['uuid' => 'u-1', 'reason' => 'legal-hold']], $this->gate(null, true, 'immutable until 2030')->erasureBlock($object));
		$this->assertSame(['held', ['uuid' => 'u-1', 'reason' => 'immutable until 2030']], $this->gate(null, false, 'immutable until 2030')->erasureBlock($object));
		$this->assertNull($this->gate(null, false, null)->erasureBlock($object));
	}

	public function testImmutabilityIsAnyHoldReason(): void {
		$this->assertTrue($this->gate(null, false, 'immutable')->isImmutable(new ObjectEntity()));
		$this->assertFalse($this->gate(null, true, null)->isImmutable(new ObjectEntity()));
	}

	public function testAnInvitationWithARecipientIsAnEmailShare(): void {
		$protection = new LinkProtection(null, null);

		$this->assertSame(IShare::TYPE_LINK, (new LinkInvitation(null, 1, $protection))->shareType());
		$this->assertSame(IShare::TYPE_EMAIL, (new LinkInvitation('jan@example.org', 1, $protection))->shareType());
	}
}
