<?php

/**
 * The object-follow node: followed, present and refused followers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\FlowRunActor;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadCheck;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectStepRights;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectFollowNode;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectFollowNodeTest extends TestCase {

	/**
	 * Existing follows as "uid|uuid" => notify.
	 *
	 * @var array<string, bool|null>
	 */
	private array $following = [];

	/**
	 * Every stored follow.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $stored = [];

	/**
	 * The users who may read the objects.
	 *
	 * @var array<int, string>
	 */
	private array $readers = ['anna', 'bob'];

	private bool $mayUpdate = true;

	private ?string $ranAs = null;

	private function node(): ObjectFollowNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(function (IUser $user, callable $operation) {
			$this->ranAs = $user->getUID();
			return $operation();
		});
		$objects->method('find')->willReturnCallback(static function (int|string $id): ObjectEntity {
			$object = new ObjectEntity();
			$object->setUuid((string)$id);
			$object->setRegister('7');
			$object->setSchema('9');
			return $object;
		});

		$rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$rights->method('mayUpdateObject')->willReturnCallback(fn (): bool => $this->mayUpdate);

		$readRights = $this->createMock(ObjectReadRightsInterface::class);
		$readRights->method('mayRead')->willReturnCallback(fn (string $userId): bool => in_array($userId, $this->readers, true));

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());

		$follows = $this->createMock(ObjectFollowsInterface::class);
		$follows->method('isFollowing')->willReturnCallback(fn (string $userId, string $objectUuid): bool => array_key_exists($userId . '|' . $objectUuid, $this->following));
		$follows->method('restoreFollow')->willReturnCallback(function (string $userId, array $follow): void {
			$this->stored[] = [$userId, $follow];
		});

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => $this->user($uid));

		return new ObjectFollowNode(
			new ObjectStepRights($objects, $rights, new ObjectReadCheck($readRights, $schemas)),
			new FlowRunActor($users, $this->createMock(IGroupManager::class)),
			$follows,
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}

	private function user(string $uid): ?IUser {
		if (in_array($uid, ['sync-bot', 'anna', 'bob', 'carl'], true) === false) {
			return null;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('isEnabled')->willReturn(true);

		return $user;
	}

	/**
	 * @param list<array<string, mixed>> $records
	 *
	 * @return list<array<string, mixed>>
	 */
	private function follow(array $records, array $config, array $context = ['runAs' => 'sync-bot']): array {
		$items = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out   = $this->node()->execute(new FlowNodeCall(items: $items, config: $config, context: $context));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	private const CONFIG = ['uuid' => '{{case}}', 'userId' => '{{watcher}}'];

	public function testWatchersFollowTheirObject(): void {
		$this->following['bob|case-1'] = null;
		$out = $this->follow(
			[['case' => 'case-1', 'watcher' => 'anna'], ['case' => 'case-1', 'watcher' => 'bob'], ['case' => 'case-1', 'watcher' => 'carl'], ['case' => 'case-1', 'watcher' => 'ghost']],
			self::CONFIG
		);

		$this->assertSame('sync-bot', $this->ranAs);
		$this->assertSame([
			['userId' => 'anna', 'outcome' => 'followed'],
			['userId' => 'bob', 'outcome' => 'present'],
			['userId' => 'carl', 'outcome' => 'refused', 'reason' => 'may not read the object'],
			['userId' => 'ghost', 'outcome' => 'refused', 'reason' => 'not an enabled user account'],
		], array_column($out, '_follow'));
		$this->assertSame([['anna', ['objectUuid' => 'case-1', 'register' => '7', 'schema' => '9', 'notify' => null]]], $this->stored);
	}

	/**
	 * A dry run decides every follow like a run, writes none, and marks each item with its `_write`.
	 */
	public function testADryRunDecidesEveryFollowAndWritesNone(): void {
		$this->following['bob|case-1'] = null;
		$items = array_map(
			static fn (array $r): array => FlowItems::item(json: $r),
			[['case' => 'case-1', 'watcher' => 'anna'], ['case' => 'case-1', 'watcher' => 'bob'], ['case' => 'case-1', 'watcher' => 'ghost']]
		);
		$node = $this->node();

		$out = array_map(static fn (array $i): array => $i[FlowItems::JSON], $node->simulate(new FlowNodeCall(items: $items, config: self::CONFIG + ['notify' => true], context: ['runAs' => 'sync-bot'])));

		$this->assertSame([], $this->stored);
		$this->assertSame(['followed', 'present', 'refused'], array_column(array_column($out, '_follow'), 'outcome'));
		$this->assertSame([
			['outcome' => 'created', 'uuid' => null, 'error' => null],
			['outcome' => 'unchanged', 'uuid' => null, 'error' => null],
			['outcome' => 'skipped', 'uuid' => null, 'error' => 'not an enabled user account'],
		], array_column($out, '_write'));

		// The same node writes again on a real run after the dry run.
		$node->execute(new FlowNodeCall(items: [$items[0]], config: self::CONFIG, context: ['runAs' => 'sync-bot']));
		$this->assertCount(1, $this->stored);
	}

	/**
	 * A dry run keeps the run's own refusals: an object the run may not change still fails the step.
	 */
	public function testADryRunStillRefusesAnObjectTheRunMayNotChange(): void {
		$this->mayUpdate = false;
		$this->expectException(RuntimeException::class);
		$this->node()->simulate(new FlowNodeCall(items: [FlowItems::item(json: ['case' => 'case-1', 'watcher' => 'anna'])], config: self::CONFIG, context: ['runAs' => 'sync-bot']));
	}

	public function testANotifySwitchIsAppliedToAnExistingFollow(): void {
		$this->following['bob|case-1'] = null;

		$out = $this->follow([['case' => 'case-1', 'watcher' => 'bob']], self::CONFIG + ['notify' => false]);

		$this->assertSame('present', $out[0]['_follow']['outcome']);
		$this->assertFalse($this->stored[0][1]['notify']);
	}

	public function testAnObjectTheRunMayNotChangeFailsTheStep(): void {
		$this->mayUpdate = false;
		$this->expectException(RuntimeException::class);
		$this->follow([['case' => 'case-1', 'watcher' => 'anna']], self::CONFIG);
	}

	public function testAnItemWithoutObjectFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->follow([['watcher' => 'anna']], ['userId' => '{{watcher}}']);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'no user' => [['uuid' => 'x']],
			'notify not a switch' => [['userId' => 'anna', 'notify' => 'yes']],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAConfigTheStepCannotRunIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node()->validateConfig($config);
	}
}
