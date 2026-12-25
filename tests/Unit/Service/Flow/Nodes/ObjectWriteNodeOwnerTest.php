<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * The `owner` option of the object-write step.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
class ObjectWriteNodeOwnerTest extends TestCase {

	/**
	 * The object store.
	 *
	 * @var MockObject&ObjectService
	 */
	private $objects;

	/**
	 * The ownership service.
	 *
	 * @var MockObject&ObjectOwnershipServiceInterface
	 */
	private $ownership;

	/**
	 * System under test.
	 *
	 * @var ObjectWriteNode
	 */
	private ObjectWriteNode $node;

	/**
	 * Who the ownership service was asked about, as the session user at the time.
	 *
	 * @var array<int, string|null>
	 */
	private array $askedAs = [];

	/**
	 * The acting user runAs() set for the callable.
	 *
	 * @var string|null
	 */
	private ?string $actingAs = null;

	/**
	 * Wire the step with a run identity `sync` and the accounts `kees`, `ex-jan` (disabled) and `anna`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$register = new Register();
		$register->setId(1);
		$register->setSlug('dossiq');

		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('case');

		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) {
				$previous = $this->actingAs;
				$this->actingAs = $user->getUID();
				try {
					return $operation();
				} finally {
					$this->actingAs = $previous;
				}
			}
		);

		$registers = $this->createMock(originalClassName: RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(originalClassName: SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($schema);
		$schemas->method('find')->willReturn($schema);

		// `sync` runs the flow; `kees` is an active colleague, `ex-jan` a disabled
		// account of somebody who left. Both exist; anything else does not.
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				if ($uid !== 'sync') {
					return null;
				}

				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn(true);
				return $user;
			}
		);
		$userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => in_array($uid, ['sync', 'kees', 'ex-jan', 'anna'], true)
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static fn (string $app, string $key, int $default = 0): int => $default
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []): string {
				if ($parameters === []) {
					return $text;
				}

				return vsprintf($text, $parameters);
			}
		);

		$this->ownership = $this->createMock(originalClassName: ObjectOwnershipServiceInterface::class);

		$this->node = new ObjectWriteNode(
			stores: new ObjectWriteStores(objects: $this->objects, registers: $registers, schemas: $schemas),
			platform: new ObjectWritePlatform(userManager: $userManager, appConfig: $appConfig, ownership: $this->ownership),
			presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(originalClassName: IURLGenerator::class))
		);
	}//end setUp()

	/**
	 * The run identity may assign; every question is recorded with the acting user.
	 *
	 * @param bool $may The answer.
	 *
	 * @return void
	 */
	private function mayAssign(bool $may): void {
		$this->ownership->method('mayAssign')->willReturnCallback(
			function (OwnedRecord $record) use ($may): bool {
				$this->askedAs[] = $this->actingAs;
				return $may;
			}
		);
	}//end mayAssign()

	/**
	 * An upsert matching on `@self.uuid`, with an owner template.
	 *
	 * @param array<string, mixed> $overrides Config overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function config(array $overrides = []): array {
		return array_merge(
			[
				'register' => 'dossiq',
				'schema' => 'case',
				'operation' => ObjectWriteNode::OP_UPSERT,
				'fields' => ['title' => '{{title}}'],
				'match' => [['property' => '@self.uuid', 'value' => '{{uuid}}']],
				'owner' => '{{case.behandelaar}}',
				'itemOutcomes' => true,
			],
			$overrides
		);
	}//end config()

	/**
	 * A stored object.
	 *
	 * @param string $uuid  The uuid.
	 * @param string $owner The owner.
	 *
	 * @return ObjectEntity
	 */
	private function stored(string $uuid, string $owner): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setOwner($owner);
		$entity->setObject(['title' => 'Old']);

		return $entity;
	}//end stored()

	/**
	 * Run the step over one item.
	 *
	 * @param array<string, mixed> $json   The item.
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return array<string, mixed> The `_write` record of the output item.
	 */
	private function write(array $json, array $config): array {
		$out = $this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: $json)], config: $config, context: ['runAs' => 'sync']));

		return (array)($out[0][FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY] ?? []);
	}//end write()

	/**
	 * Nothing matches: the step inserts.
	 *
	 * @return void
	 */
	private function nothingStored(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->objects->method('find')->willReturn(null);
	}//end nothingStored()

	/**
	 * One object matches.
	 *
	 * @param ObjectEntity $entity The stored object.
	 *
	 * @return void
	 */
	private function storedIs(ObjectEntity $entity): void {
		$this->objects->method('findAll')->willReturn([$entity]);
		$this->objects->method('find')->willReturn($entity);
	}//end storedIs()

	/**
	 * Scenario: a created record is owned by the named user, also a disabled one, and the run identity writes it.
	 *
	 * @return void
	 */
	public function testACreatedRecordIsOwnedByTheNamedUser(): void {
		$this->mayAssign(may: true);
		$this->nothingStored();
		$saved = null;
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntity {
				$saved = $options;
				return $this->stored(uuid: 'new-1', owner: (string)$options->actor->owner);
			}
		);
		$this->ownership->expects($this->never())->method('assign');

		$record = $this->write(json: ['uuid' => 'new-1', 'title' => 'A', 'case' => ['behandelaar' => 'ex-jan']], config: $this->config());

		$this->assertSame(expected: 'ex-jan', actual: $saved->actor->owner, message: 'the explicit owner, a disabled account');
		$this->assertSame(expected: 'sync', actual: $saved->actor->currentUser->getUID(), message: 'the run identity writes it');
		$this->assertSame(expected: 'ex-jan', actual: $record['owner']);
		$this->assertSame(expected: ['sync'], actual: $this->askedAs, message: 'the right is asked of the run identity, inside runAs');
	}//end testACreatedRecordIsOwnedByTheNamedUser()

	/**
	 * Scenario: an update moves the owner through the ownership service, with its audit entry.
	 *
	 * @return void
	 */
	public function testAnUpdateMovesTheOwner(): void {
		$this->mayAssign(may: true);
		$stored = $this->stored(uuid: 'u-1', owner: 'anna');
		$this->storedIs(entity: $stored);
		$this->objects->method('saveObject')->willReturn($stored);
		$this->objects->method('patchObject')->willReturn($stored);
		$handedTo = null;
		$this->ownership->expects($this->once())->method('assign')->willReturnCallback(
			function (OwnedRecord $record, OwnershipHandover $handover) use (&$handedTo): array {
				$handedTo = [$record->previousOwner, $handover->newOwner, $handover->cascade, $this->actingAs];
				return ['changed' => true];
			}
		);

		$record = $this->write(json: ['uuid' => 'u-1', 'title' => 'B', 'case' => ['behandelaar' => 'kees']], config: $this->config());

		$this->assertSame(expected: ['anna', 'kees', false, 'sync'], actual: $handedTo);
		$this->assertSame(expected: 'kees', actual: $record['owner']);
		$this->assertTrue(condition: $record['ownerChanged']);
	}//end testAnUpdateMovesTheOwner()

	/**
	 * An unchanged object still moves to a new owner: a reassignment alone is a change.
	 *
	 * @return void
	 */
	public function testAnUnchangedObjectStillMovesToItsNewOwner(): void {
		$this->mayAssign(may: true);
		$stored = $this->stored(uuid: 'u-1', owner: 'anna');
		$this->storedIs(entity: $stored);
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');
		$this->ownership->expects($this->once())->method('assign')->willReturn(['changed' => true]);

		$record = $this->write(
			json: ['uuid' => 'u-1', 'title' => 'Old', 'case' => ['behandelaar' => 'kees']],
			config: $this->config(overrides: ['compare' => 'semantic', 'replace' => true])
		);

		$this->assertSame(expected: FlowWriteOutcomes::UNCHANGED, actual: $record['outcome']);
		$this->assertTrue(condition: $record['ownerChanged']);
	}//end testAnUnchangedObjectStillMovesToItsNewOwner()

	/**
	 * An object its owner already holds is not handed over again.
	 *
	 * @return void
	 */
	public function testTheSameOwnerIsNotHandedOverAgain(): void {
		$this->mayAssign(may: true);
		$stored = $this->stored(uuid: 'u-1', owner: 'kees');
		$this->storedIs(entity: $stored);
		$this->objects->method('patchObject')->willReturn($stored);
		$this->ownership->expects($this->never())->method('assign');

		$record = $this->write(json: ['uuid' => 'u-1', 'title' => 'B', 'case' => ['behandelaar' => 'kees']], config: $this->config());

		$this->assertFalse(condition: $record['ownerChanged']);
	}//end testTheSameOwnerIsNotHandedOverAgain()

	/**
	 * Scenario: an unknown user on create falls back to the run identity and reports `ownerUnresolved`.
	 *
	 * @return void
	 */
	public function testAnUnknownUserFallsBackOnCreate(): void {
		$this->mayAssign(may: true);
		$this->nothingStored();
		$saved = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntity {
				$saved = $options;
				return $this->stored(uuid: 'new-1', owner: 'sync');
			}
		);

		$record = $this->write(json: ['uuid' => 'new-1', 'title' => 'A', 'case' => ['behandelaar' => 'nobody']], config: $this->config());

		$this->assertNull(actual: $saved->actor->owner, message: 'no explicit owner: the save stamps the run identity');
		$this->assertSame(expected: 'nobody', actual: $record['ownerUnresolved']);
		$this->assertArrayNotHasKey(key: 'owner', array: $record);
	}//end testAnUnknownUserFallsBackOnCreate()

	/**
	 * Scenario: an owner that resolves to nothing leaves an update's owner unchanged and reports it.
	 *
	 * @return void
	 */
	public function testAnEmptyOwnerLeavesAnUpdateAlone(): void {
		$this->mayAssign(may: true);
		$stored = $this->stored(uuid: 'u-1', owner: 'anna');
		$this->storedIs(entity: $stored);
		$this->objects->method('patchObject')->willReturn($stored);
		$this->ownership->expects($this->never())->method('assign');

		$record = $this->write(json: ['uuid' => 'u-1', 'title' => 'B', 'case' => []], config: $this->config());

		$this->assertSame(expected: '', actual: $record['ownerUnresolved']);
		$this->assertSame(expected: FlowWriteOutcomes::UPDATED, actual: $record['outcome']);
	}//end testAnEmptyOwnerLeavesAnUpdateAlone()

	/**
	 * Scenario: a run identity without the right is refused at run time, before any write, with the reason.
	 *
	 * @return void
	 */
	public function testARunIdentityWithoutTheRightIsRefusedBeforeAnyWrite(): void {
		$this->mayAssign(may: false);
		$this->nothingStored();
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');

		try {
			$this->write(json: ['uuid' => 'new-1', 'title' => 'A', 'case' => ['behandelaar' => 'kees']], config: $this->config());
			$this->fail(message: 'the step must be refused');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString(needle: '"sync" may not assign records in schema "case"', haystack: $e->getMessage());
		}
	}//end testARunIdentityWithoutTheRightIsRefusedBeforeAnyWrite()

	/**
	 * Scenario: a step with `owner` needs its own right to be authored (the save-time check).
	 *
	 * @return void
	 */
	public function testAStepThatNamesAnOwnerRequiresTheOwnerRight(): void {
		$this->assertSame(expected: ObjectWriteNode::RIGHT_OWNER, actual: $this->node->requiredRight(config: $this->config()));
		$this->assertNull(actual: $this->node->requiredRight($this->config(overrides: ['owner' => ''])));
		$this->assertNull(actual: $this->node->requiredRight($this->config(overrides: ['owner' => null])));
		$this->assertArrayHasKey(key: ObjectWriteNode::RIGHT_OWNER, array: $this->node->declaredRights());
	}//end testAStepThatNamesAnOwnerRequiresTheOwnerRight()

	/**
	 * An owner cannot qualify a delete or a bulk write, and must be a string.
	 *
	 * @return void
	 */
	public function testTheValidatorRefusesAnOwnerItCannotApply(): void {
		$refused = [
			['owner' => ['x']],
			['owner' => '   '],
			[
				'owner' => '{{a}}', 'bulk' => true, 'replace' => true, 'payloadFrom' => 'case', 'fields' => null,
				'match' => [['property' => 'uuid', 'value' => '{{uuid}}']],
			],
		];
		foreach ($refused as $overrides) {
			$config = array_filter($this->config(overrides: $overrides), static fn ($value): bool => $value !== null);
			try {
				$this->node->validateConfig($config);
				$this->fail(message: 'refused: ' . json_encode($overrides));
			} catch (UnexpectedValueException $e) {
				$this->assertStringContainsString(needle: '"owner"', haystack: $e->getMessage());
			}
		}

		$this->expectException(exception: UnexpectedValueException::class);
		$this->node->validateConfig(
			[
				'register' => 'dossiq', 'schema' => 'case', 'operation' => 'delete', 'confirmDelete' => true,
				'match' => [['property' => 'uuid', 'value' => '{{uuid}}']], 'owner' => '{{a}}',
			]
		);
	}//end testTheValidatorRefusesAnOwnerItCannotApply()

	/**
	 * The dry run reports the owner it would set and whether the object would move, writing nothing.
	 *
	 * @return void
	 */
	public function testTheDryRunReportsTheOwnerItWouldSet(): void {
		$this->mayAssign(may: true);
		$this->storedIs(entity: $this->stored(uuid: 'u-1', owner: 'anna'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');
		$this->ownership->expects($this->never())->method('assign');

		$out = $this->node->simulate(new FlowNodeCall(
			items: [FlowItems::item(json: ['uuid' => 'u-1', 'title' => 'B', 'case' => ['behandelaar' => 'kees']])],
			config: $this->config(),
			context: ['runAs' => 'sync']
		));
		$record = $out[0][FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY];

		$this->assertSame(expected: 'kees', actual: $record['owner']);
		$this->assertTrue(condition: $record['ownerChanged']);
	}//end testTheDryRunReportsTheOwnerItWouldSet()

	/**
	 * The dry run of a run identity without the right is refused with the same reason.
	 *
	 * @return void
	 */
	public function testTheDryRunRefusesWithoutTheRight(): void {
		$this->mayAssign(may: false);
		$this->storedIs(entity: $this->stored(uuid: 'u-1', owner: 'anna'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'may not assign records');
		$this->node->simulate(new FlowNodeCall(
			items: [FlowItems::item(json: ['uuid' => 'u-1', 'case' => ['behandelaar' => 'kees']])],
			config: $this->config(),
			context: ['runAs' => 'sync']
		));
	}//end testTheDryRunRefusesWithoutTheRight()

	/**
	 * A step without `owner` never asks the ownership service anything.
	 *
	 * @return void
	 */
	public function testAStepWithoutAnOwnerIsUntouched(): void {
		$this->nothingStored();
		$this->objects->method('saveObject')->willReturn($this->stored(uuid: 'new-1', owner: 'sync'));
		$this->ownership->expects($this->never())->method('mayAssign');
		$this->ownership->expects($this->never())->method('assign');

		$config = $this->config();
		unset($config['owner']);
		$record = $this->write(json: ['uuid' => 'new-1', 'title' => 'A'], config: $config);

		$this->assertArrayNotHasKey(key: 'owner', array: $record);
		$this->assertArrayNotHasKey(key: 'ownerUnresolved', array: $record);
	}//end testAStepWithoutAnOwnerIsUntouched()
}//end class
