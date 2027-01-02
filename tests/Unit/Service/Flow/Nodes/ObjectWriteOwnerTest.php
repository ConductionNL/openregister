<?php

/**
 * ObjectWriteOwner: an object-write step's `owner` is resolved, authorised and assigned.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerTarget;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordOwnerAssignmentInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteChecks;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOwner;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItemOwner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSync::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOwnerPort::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\OwnerTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOwner::class)]
final class ObjectWriteOwnerTest extends TestCase {

	/** @var IUserManager&MockObject */
	private IUserManager $users;

	/** @var RecordOwnerAssignmentInterface&MockObject */
	private RecordOwnerAssignmentInterface $ownership;

	/**
	 * Accounts alice, bob and the run identity "flowbot" exist.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->users = $this->createMock(IUserManager::class);
		$this->users->method('get')->willReturnCallback(
			fn (string $uid): ?IUser => in_array($uid, ['alice', 'bob', 'flowbot'], true) ? $this->user($uid) : null
		);
		$this->ownership = $this->createMock(RecordOwnerAssignmentInterface::class);
	}//end setUp()

	/**
	 * A user.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The owner helper, with or without owner assignment on the instance.
	 *
	 * @param bool $withOwnership Whether owner assignment is available.
	 *
	 * @return ObjectWriteOwner
	 */
	private function owner(bool $withOwnership = true): ObjectWriteOwner {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf(str_replace(['%1$s', '%2$s'], '%s', $text), $params));

		return new ObjectWriteOwner(
			new ObjectWritePlatform(
				userManager: $this->users,
				appConfig: $this->createMock(IAppConfig::class),
				checks: new ObjectWriteChecks(ownership: $withOwnership ? $this->ownership : null)
			),
			$l10n
		);
	}//end owner()

	/**
	 * A plan run by flowbot in register 3, schema "zaak" (id 9).
	 *
	 * @param array<string, mixed> $config The step config.
	 *
	 * @return ObjectWritePlan
	 */
	private function plan(array $config): ObjectWritePlan {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('zaak');

		return new ObjectWritePlan(config: $config, owner: $this->user('flowbot'), register: $register, schema: $schema);
	}//end plan()

	/**
	 * An item with the given json.
	 *
	 * @param array<string, mixed> $json The item's json.
	 *
	 * @return ObjectWriteItem
	 */
	private function item(array $json = []): ObjectWriteItem {
		return new ObjectWriteItem(['json' => $json], 0);
	}//end item()

	/**
	 * A stored object owned by the given user.
	 *
	 * @param string|null $owner The owner.
	 *
	 * @return ObjectEntity
	 */
	private function stored(?string $owner): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setOwner($owner);

		return $object;
	}//end stored()

	/**
	 * Only a non-empty owner value names one.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyOwnerNamesOne(): void {
		$this->assertFalse(ObjectWriteOwner::named([]));
		$this->assertFalse(ObjectWriteOwner::named(['owner' => '']));
		$this->assertTrue(ObjectWriteOwner::named(['owner' => 'alice']));
		$this->assertTrue(ObjectWriteOwner::named(['owner' => ['{{ a }}']]));
	}//end testOnlyANonEmptyOwnerNamesOne()

	/**
	 * A step that names an owner is refused where owner assignment is not available.
	 *
	 * @return void
	 */
	public function testGuardRefusesAnOwnerWithoutOwnerAssignment(): void {
		$this->owner(withOwnership: false)->guard($this->plan([]));
		$this->owner()->guard($this->plan(['owner' => 'alice']));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This step names an owner, but owner assignment is not available on this instance.');
		$this->owner(withOwnership: false)->guard($this->plan(['owner' => 'alice']));
	}//end testGuardRefusesAnOwnerWithoutOwnerAssignment()

	/**
	 * Without an owner nothing is resolved.
	 *
	 * @return void
	 */
	public function testNoOwnerResolvesNothing(): void {
		$item = $this->item();
		$this->owner()->resolve($this->plan([]), $item);

		$this->assertNull($item->ownership->uid);
		$this->assertNull($item->ownership->unresolved);
	}//end testNoOwnerResolvesNothing()

	/**
	 * The first candidate that is an account, trimmed, wins; a new record for someone else is checked for assign on a draft.
	 *
	 * @return void
	 */
	public function testTheFirstAccountWinsAndANewRecordIsChecked(): void {
		$item = $this->item(['assignee' => ' ghost ', 'backup' => ' bob ']);
		$item->payload = ['title' => 'T', '@self' => ['organisation' => 'org-1']];
		$this->ownership->expects($this->once())->method('mayAssignOwner')->with(
			$this->callback(static fn (OwnerTarget $target): bool => ($target->object->getObject()['title'] ?? null) === 'T'
				&& $target->object->getRegister() === '3' && $target->object->getSchema() === '9'
				&& $target->object->getOrganisation() === 'org-1'
				&& $target->scope->register->getId() === 3 && $target->scope->schema->getId() === 9)
		)->willReturn(true);

		$this->owner()->resolve($this->plan(['owner' => ['{{ missing }}', '{{ assignee }}', '{{ backup }}']]), $item);

		$this->assertSame('bob', $item->ownership->uid);
		$this->assertNull($item->ownership->unresolved);
		$this->assertFalse($item->ownership->changed);
		$this->assertFalse($item->ownership->fromRunIdentity);
	}//end testTheFirstAccountWinsAndANewRecordIsChecked()

	/**
	 * When no candidate is an account, the first one that named something is reported.
	 *
	 * @return void
	 */
	public function testAnUnresolvedOwnerReportsTheFirstNamedUid(): void {
		$item = $this->item(['a' => ['not', 'a', 'uid'], 'b' => 42, 'c' => 'carol']);
		$this->ownership->expects($this->never())->method('mayAssignOwner');

		$this->owner()->resolve($this->plan(['owner' => ['{{ a }}', '{{ b }}', '{{ c }}']]), $item);

		$this->assertNull($item->ownership->uid);
		$this->assertSame('42', $item->ownership->unresolved);
	}//end testAnUnresolvedOwnerReportsTheFirstNamedUid()

	/**
	 * Nothing named at all reports an empty uid, without asking for an account.
	 *
	 * @return void
	 */
	public function testNothingNamedReportsAnEmptyUid(): void {
		$item = $this->item();
		$this->users->expects($this->never())->method('get');

		$this->owner()->resolve($this->plan(['owner' => '{{ missing }}']), $item);

		$this->assertSame('', $item->ownership->unresolved);
	}//end testNothingNamedReportsAnEmptyUid()

	/**
	 * A new record the run identity will own itself needs no assign check.
	 *
	 * @return void
	 */
	public function testANewRecordForTheRunIdentityIsNotChecked(): void {
		$item = $this->item();
		$this->ownership->expects($this->never())->method('mayAssignOwner');

		$this->owner()->resolve($this->plan(['owner' => 'flowbot']), $item);

		$this->assertSame('flowbot', $item->ownership->uid);
	}//end testANewRecordForTheRunIdentityIsNotChecked()

	/**
	 * A matched record whose owner stays the same is not checked; one whose owner changes is, on the stored record.
	 *
	 * @return void
	 */
	public function testAMatchedRecordIsCheckedOnlyWhenItsOwnerChanges(): void {
		$same = $this->item();
		$same->matched = $this->stored('alice');
		$this->ownership->expects($this->once())->method('mayAssignOwner')->with(
			$this->callback(static fn (OwnerTarget $target): bool => $target->object->getUuid() === 'obj-1' && $target->object->getOwner() === 'flowbot')
		)->willReturn(true);

		$this->owner()->resolve($this->plan(['owner' => 'alice']), $same);
		$this->assertFalse($same->ownership->changed);

		$changed = $this->item();
		$changed->matched = $this->stored('flowbot');
		$this->owner()->resolve($this->plan(['owner' => 'alice']), $changed);
		$this->assertTrue($changed->ownership->changed);
		$this->assertTrue($changed->ownership->fromRunIdentity);
	}//end testAMatchedRecordIsCheckedOnlyWhenItsOwnerChanges()

	/**
	 * A refused assignment names the run identity and the schema.
	 *
	 * @return void
	 */
	public function testARefusedAssignmentThrows(): void {
		$item = $this->item();
		$item->matched = $this->stored('bob');
		$this->ownership->method('mayAssignOwner')->willReturn(false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the run\'s acting identity "flowbot" may not assign records in schema "zaak"');
		$this->owner()->resolve($this->plan(['owner' => 'alice']), $item);
	}//end testARefusedAssignmentThrows()

	/**
	 * Apply hands the record over, quietly when the run identity was its owner, and reports the change.
	 *
	 * @return void
	 */
	public function testApplyAssignsTheOwner(): void {
		$item = $this->item();
		$item->ownership->uid = 'alice';
		$item->ownership->fromRunIdentity = true;
		$object = $this->stored('flowbot');
		$target = $this->owner()->target($this->plan([]), $object);
		$this->ownership->expects($this->once())->method('assignOwner')->with(
			$target,
			$this->callback(static fn (OwnerHandoff $handoff): bool => $handoff->newOwner === 'alice' && $handoff->callerNotice === CallerNotice::Skip)
		)->willReturn(true);

		$this->assertSame($object, $this->owner()->apply($target, $item));
		$this->assertTrue($item->ownership->changed);
	}//end testApplyAssignsTheOwner()

	/**
	 * Apply does nothing without an owner, without owner assignment, or when the record already has that owner.
	 *
	 * @return void
	 */
	public function testApplyDoesNothingWhenThereIsNothingToHandOver(): void {
		$this->ownership->expects($this->never())->method('assignOwner');
		$object = $this->stored('alice');
		$target = $this->owner()->target($this->plan([]), $object);

		foreach ([[null, true], ['bob', false], ['alice', true]] as [$owner, $withOwnership]) {
			$item = $this->item();
			$item->ownership->uid = $owner;
			$item->ownership->changed = true;
			$this->assertSame($object, $this->owner($withOwnership)->apply($target, $item));
			$this->assertFalse($item->ownership->changed);
		}
	}//end testApplyDoesNothingWhenThereIsNothingToHandOver()
}//end class
