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
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteChecks;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\RecordOwnerAssignment;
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
	 * The collaborators a second node is built from.
	 *
	 * @var array{registers: RegisterMapper, schemas: SchemaMapper, platform: ObjectWritePlatform, presentation: FlowNodePresentation}
	 */
	private array $parts;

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

		// `sync` runs the flow; `kees` and `anna` are colleagues, `ex-jan` a disabled
		// account of somebody who left. The directory matches a uid regardless of case
		// and answers with its own spelling; anything else does not exist.
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				$known = strtolower($uid);
				if (in_array($known, ['sync', 'kees', 'ex-jan', 'anna'], true) === false) {
					return null;
				}

				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn($known);
				$user->method('isEnabled')->willReturn($known !== 'ex-jan');
				return $user;
			}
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

		$this->parts = [
			'registers' => $registers,
			'schemas' => $schemas,
			'platform' => new ObjectWritePlatform(userManager: $userManager, appConfig: $appConfig, checks: new ObjectWriteChecks(ownership: new RecordOwnerAssignment($this->ownership))),
			'presentation' => new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(originalClassName: IURLGenerator::class)),
		];
		$this->node = new ObjectWriteNode(
			stores: new ObjectWriteStores(objects: $this->objects, registers: $registers, schemas: $schemas),
			platform: $this->parts['platform'],
			presentation: $this->parts['presentation']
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

		$record = $this->write(json: ['uuid' => 'new-1', 'title' => 'A', 'case' => ['behandelaar' => 'kees']], config: $this->config());
		$this->assertSame(expected: FlowWriteOutcomes::FAILED, actual: $record['outcome']);
		$this->assertStringContainsString(needle: '"sync" may not assign records in schema "case"', haystack: (string)$record['error']);

		// Without item outcomes or `onError: continue`, the refusal stops the step.
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'may not assign records');
		$this->write(
			json: ['uuid' => 'new-1', 'title' => 'A', 'case' => ['behandelaar' => 'kees']],
			config: $this->config(overrides: ['itemOutcomes' => false])
		);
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
			['owner' => []],
			['owner' => ['{{a}}', 5]],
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

		$out = $this->node->simulate(
			call: new FlowNodeCall(
				items: [FlowItems::item(json: ['uuid' => 'u-1', 'case' => ['behandelaar' => 'kees']])],
				config: $this->config(),
				context: ['runAs' => 'sync']
			)
		);
		$record = $out[0][FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY];

		$this->assertSame(expected: FlowWriteOutcomes::FAILED, actual: $record['outcome']);
		$this->assertStringContainsString(needle: 'may not assign records', haystack: (string)$record['error']);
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
	/**
	 * Finding 1: an update the run identity may not hand over is refused before anything of it is written.
	 *
	 * The assign rule here depends on the stored record, which a probe without data could not show.
	 *
	 * @return void
	 */
	public function testAnUpdateThatMayNotBeHandedOverWritesNothing(): void {
		$asked = [];
		$this->ownership->method('mayAssign')->willReturnCallback(
			static function (OwnedRecord $record) use (&$asked): bool {
				$asked[] = $record->object->getUuid();
				return $record->object->getUuid() !== 'u-1';
			}
		);
		$this->storedIs(entity: $this->stored(uuid: 'u-1', owner: 'anna'));
		$this->objects->expects($this->never())->method('patchObject');
		$this->objects->expects($this->never())->method('saveObject');
		$this->ownership->expects($this->never())->method('assign');

		$record = $this->write(
			json: ['uuid' => 'u-1', 'title' => 'B', 'case' => ['behandelaar' => 'kees']],
			config: $this->config(overrides: ['onError' => 'continue'])
		);

		$this->assertSame(expected: ['u-1'], actual: $asked, message: 'the stored record itself is asked about');
		$this->assertSame(expected: FlowWriteOutcomes::FAILED, actual: $record['outcome']);
	}//end testAnUpdateThatMayNotBeHandedOverWritesNothing()

	/**
	 * Finding 2: a create is asked about the record it would create, with its data and organisation.
	 *
	 * @return void
	 */
	public function testACreateIsAskedAboutTheRecordItWouldCreate(): void {
		$asked = null;
		$this->ownership->method('mayAssign')->willReturnCallback(
			static function (OwnedRecord $record) use (&$asked): bool {
				$asked = $record->object;
				return ($record->object->getObject()['title'] ?? '') !== 'Secret';
			}
		);
		$this->nothingStored();
		$this->objects->expects($this->never())->method('saveObject');

		$record = $this->write(
			json: ['uuid' => 'new-1', 'title' => 'Secret', 'org' => 'org-1', 'case' => ['behandelaar' => 'kees']],
			config: $this->config(overrides: ['fields' => ['title' => '{{title}}', '@self' => ['organisation' => '{{org}}']]])
		);

		$this->assertSame(expected: FlowWriteOutcomes::FAILED, actual: $record['outcome']);

		$this->assertSame(expected: 'Secret', actual: $asked->getObject()['title']);
		$this->assertNull(actual: $asked->getOwner(), message: 'asked about an unowned record, so ownership cannot answer yes');
		$this->assertSame(expected: 'org-1', actual: $asked->getOrganisation());
	}//end testACreateIsAskedAboutTheRecordItWouldCreate()

	/**
	 * Finding 3: the owner is stored as the directory spells the uid.
	 *
	 * @return void
	 */
	public function testTheOwnerIsStoredAsTheDirectorySpellsIt(): void {
		$this->mayAssign(may: true);
		$this->nothingStored();
		$saved = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): ObjectEntity {
				$saved = $options;
				return $this->stored(uuid: 'new-1', owner: (string)$options->actor->owner);
			}
		);

		$record = $this->write(json: ['uuid' => 'new-1', 'title' => 'A', 'case' => ['behandelaar' => 'KEES']], config: $this->config());

		$this->assertSame(expected: 'kees', actual: $saved->actor->owner);
		$this->assertSame(expected: 'kees', actual: $record['owner']);
	}//end testTheOwnerIsStoredAsTheDirectorySpellsIt()

	/**
	 * Finding 4: only a handover of a record the run identity held is quiet; anybody else's previous owner is told.
	 *
	 * @return void
	 */
	public function testOnlyTheRunIdentitysOwnRecordsChangeHandsQuietly(): void {
		$this->mayAssign(may: true);
		$quiet = [];
		$this->ownership->method('assign')->willReturnCallback(
			static function (OwnedRecord $record, OwnershipHandover $handover) use (&$quiet): array {
				$quiet[(string)$record->previousOwner] = $handover->quietForCaller;
				return ['changed' => true];
			}
		);

		foreach (['sync', 'anna'] as $previous) {
			$stored = $this->stored(uuid: 'u-' . $previous, owner: $previous);
			$node = $this->nodeOver(stored: $stored);
			$node->execute(
				call: new FlowNodeCall(
					items: [FlowItems::item(json: ['uuid' => 'u-' . $previous, 'title' => 'B', 'case' => ['behandelaar' => 'kees']])],
					config: $this->config(),
					context: ['runAs' => 'sync']
				)
			);
		}

		$this->assertSame(expected: ['sync' => true, 'anna' => false], actual: $quiet);
	}//end testOnlyTheRunIdentitysOwnRecordsChangeHandsQuietly()

	/**
	 * A list of candidates falls back to the next when one names no account, and a boolean names nobody.
	 *
	 * @return void
	 */
	public function testTheNextCandidateIsTriedAndABooleanNamesNobody(): void {
		$this->mayAssign(may: true);
		$stored = $this->stored(uuid: 'u-1', owner: 'sync');
		$this->storedIs(entity: $stored);
		$this->objects->method('patchObject')->willReturn($stored);
		$this->ownership->method('assign')->willReturn(['changed' => true]);
		$candidates = ['owner' => ['{{case.behandelaar}}', '{{case.melder}}']];

		$fallback = $this->write(
			json: ['uuid' => 'u-1', 'title' => 'B', 'case' => ['behandelaar' => 'nobody', 'melder' => 'anna']],
			config: $this->config(overrides: $candidates)
		);
		$boolean = $this->write(
			json: ['uuid' => 'u-1', 'title' => 'C', 'case' => ['behandelaar' => true]],
			config: $this->config()
		);

		$this->assertSame(expected: 'anna', actual: $fallback['owner']);
		$this->assertSame(expected: '', actual: $boolean['ownerUnresolved']);
		$this->assertArrayNotHasKey(key: 'owner', array: $boolean);
	}//end testTheNextCandidateIsTriedAndABooleanNamesNobody()

	/**
	 * Finding 5: the step report counts the objects that moved, also those otherwise unchanged.
	 *
	 * @return void
	 */
	public function testTheStepReportCountsOwnerChanges(): void {
		$this->mayAssign(may: true);
		$this->storedIs(entity: $this->stored(uuid: 'u-1', owner: 'anna'));
		$this->ownership->method('assign')->willReturn(['changed' => true]);
		$report = new FlowStepReport();

		$this->node->execute(
			call: new FlowNodeCall(
				items: [FlowItems::item(json: ['uuid' => 'u-1', 'title' => 'Old', 'case' => ['behandelaar' => 'kees']])],
				config: $this->config(overrides: ['compare' => 'semantic', 'replace' => true]),
				context: ['runAs' => 'sync', FlowStepReport::CONTEXT_KEY => $report]
			)
		);

		$write = $report->value(key: 'write');
		$this->assertSame(expected: 1, actual: $write['ownerChanged']['count']);
		$this->assertSame(expected: 0, actual: $write['updated']['count']);
	}//end testTheStepReportCountsOwnerChanges()

	/**
	 * A node over one stored object, sharing this test's ownership service.
	 *
	 * @param ObjectEntity $stored The stored object every lookup finds.
	 *
	 * @return ObjectWriteNode The node.
	 */
	private function nodeOver(ObjectEntity $stored): ObjectWriteNode {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$objects->method('findAll')->willReturn([$stored]);
		$objects->method('find')->willReturn($stored);
		$objects->method('patchObject')->willReturn($stored);

		return new ObjectWriteNode(
			stores: new ObjectWriteStores(objects: $objects, registers: $this->parts['registers'], schemas: $this->parts['schemas']),
			platform: $this->parts['platform'],
			presentation: $this->parts['presentation']
		);
	}//end nodeOver()
}//end class
