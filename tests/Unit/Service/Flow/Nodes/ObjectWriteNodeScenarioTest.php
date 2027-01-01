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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteConfigValidator;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use RuntimeException;
use UnexpectedValueException;

/**
 * The flow-object-write-node scenarios that the main node test leaves implicit:
 * the operation vocabulary, the save-time refusals naming what is missing, the
 * run owner's RBAC and organisation reaching both the write and the lookup that
 * picks the object, and the bypass keys that a delete step cannot use.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
class ObjectWriteNodeScenarioTest extends TestCase {

	/** @var MockObject&ObjectService */
	private $objects;

	private ObjectWriteNode $node;

	/**
	 * The uid `runAs()` is inside while the callable runs; null outside it.
	 *
	 * @var string|null
	 */
	private ?string $actingAs = null;

	/** @var array<int, string|null> Every uid a lookup ran under. */
	private array $lookupsRanAs = [];

	/** @var array<int, array<string, mixed>> Every filter set a lookup sent. */
	private array $lookupFilters = [];

	/** @var array<string, mixed> */
	private array $context = ['runAs' => 'alice'];

	protected function setUp(): void {
		parent::setUp();

		$register = new Register();
		$register->setId(1);
		$register->setSlug('example-hydra-cache');

		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('example-cache-entry');

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) {
				$before = $this->actingAs;
				$this->actingAs = $user->getUID();
				try {
					return $operation();
				} finally {
					$this->actingAs = $before;
				}
			}
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($schema);
		$schemas->method('find')->willReturn($schema);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				if ($uid !== 'alice') {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn(true);

				return $user;
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static fn (string $app, string $key, int $default = 0): int => $default
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$this->node = new ObjectWriteNode(
			new ObjectWriteStores($this->objects, $registers, $schemas),
			new ObjectWritePlatform($users, $appConfig),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);

	}//end setUp()

	/**
	 * A store in which `$visibleToOwner` rows are what the owner may see and
	 * `$visibleToSession` rows are what an unscoped (sessionless) read returns.
	 *
	 * @param array<int, array{uuid: string, data: array<string, mixed>}> $visibleToOwner
	 * @param array<int, array{uuid: string, data: array<string, mixed>}> $visibleToSession
	 *
	 * @return void
	 */
	private function store(array $visibleToOwner, array $visibleToSession): void {
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = []) use ($visibleToOwner, $visibleToSession): array {
				$this->lookupsRanAs[]  = $this->actingAs;
				$this->lookupFilters[] = (array)($config['filters'] ?? []);

				$rows = $visibleToSession;
				if ($this->actingAs === 'alice') {
					$rows = $visibleToOwner;
				}

				$filters = (array)($config['filters'] ?? []);
				unset($filters['register'], $filters['schema']);

				$hits = [];
				foreach ($rows as $row) {
					foreach ($filters as $property => $value) {
						if (($row['data'][$property] ?? null) !== $value) {
							continue 2;
						}
					}

					$entity = new ObjectEntity();
					$entity->setUuid($row['uuid']);
					$entity->setObject($row['data']);
					$hits[] = $entity;
				}

				return $hits;
			}
		);

	}//end store()

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function config(array $overrides = []): array {
		return array_merge(
			[
				'register' => 'example-hydra-cache',
				'schema' => 'example-cache-entry',
				'operation' => ObjectWriteNode::OP_CREATE,
				'fields' => ['title' => '{{title}}'],
			],
			$overrides
		);

	}//end config()

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function deleteConfig(array $overrides = []): array {
		return array_merge(
			[
				'register' => 'example-hydra-cache',
				'schema' => 'example-cache-entry',
				'operation' => ObjectWriteNode::OP_DELETE,
				'confirmDelete' => true,
				'match' => [['property' => 'sourceId', 'value' => '{{retiredId}}']],
			],
			$overrides
		);

	}//end deleteConfig()

	/**
	 * @param array<int, array<string, mixed>> $records
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function items(array $records): array {
		return array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);

	}//end items()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-operation-enum-is-exactly-four-values
	 */
	public function testTheOperationEnumIsExactlyFourValues(): void {
		$operations = (new ReflectionClassConstant(ObjectWriteConfigValidator::class, 'OPERATIONS'))->getValue();
		$this->assertSame(['create', 'update', 'upsert', 'delete'], $operations);

		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($this->config(['operation' => 'patch']));

	}//end testTheOperationEnumIsExactlyFourValues()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-delete-with-no-match-block-cannot-be-saved
	 */
	public function testADeleteWithNoMatchBlockIsRefusedNamingTheMatch(): void {
		$config = $this->deleteConfig();
		unset($config['match']);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('needs at least one match property and value');
		$this->node->validateConfig($config);

	}//end testADeleteWithNoMatchBlockIsRefusedNamingTheMatch()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-delete-without-the-acknowledgement-is-refused-at-save-time
	 */
	public function testADeleteWithoutConfirmDeleteIsRefusedNamingIt(): void {
		$config = $this->deleteConfig();
		unset($config['confirmDelete']);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('"confirmDelete": true');
		$this->node->validateConfig($config);

	}//end testADeleteWithoutConfirmDeleteIsRefusedNamingIt()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-write-the-owner-may-not-perform-is-refused
	 */
	public function testACreateTheOwnerMayNotPerformFailsWithTheServicesPermissionError(): void {
		$asked = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$asked): ObjectEntity {
				$asked = ['rbac' => $_rbac, 'user' => $options->actor->currentUser?->getUID()];
				throw new RuntimeException('You do not have permission to create objects in schema example-cache-entry');
			}
		);

		try {
			$this->node->execute(new FlowNodeCall(items: $this->items([['title' => 'a']]), config: $this->config(), context: $this->context));
			$this->fail('A refused create must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertSame('You do not have permission to create objects in schema example-cache-entry', $e->getMessage(), 'the service\'s own permission error, unchanged');
		}

		$this->assertSame(['rbac' => true, 'user' => 'alice'], $asked, 'the save was asked under RBAC, as the run owner');

	}//end testACreateTheOwnerMayNotPerformFailsWithTheServicesPermissionError()

	/**
	 * Scenario "Delete is soft-delete and is audited": a successful delete asks for a tombstone as the run owner.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-delete-is-soft-delete-and-is-audited
	 *
	 * @return void
	 */
	public function testASuccessfulDeleteIsASoftDeleteAskedAsTheRunOwner(): void {
		$this->store(visibleToOwner: [['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]], visibleToSession: []);

		$asked = [];
		$this->objects->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$asked): bool {
				$asked = [
					'uuid'      => $deletion->uuid,
					'permanent' => $deletion->permanent,
					'user'      => $deletion->currentUser?->getUID(),
					'sweep'     => $_retentionSweep,
				];
				return true;
			}
		);

		$call = new FlowNodeCall(items: $this->items(records: [['retiredId' => 'r1']]), config: $this->deleteConfig(), context: $this->context);
		$out  = $this->node->execute($call);

		$this->assertCount(expectedCount: 1, haystack: $out);
		$this->assertSame(expected: ['uuid' => 'u-1', 'permanent' => false, 'user' => 'alice', 'sweep' => false], actual: $asked);

	}//end testASuccessfulDeleteIsASoftDeleteAskedAsTheRunOwner()

	/**
	 * Scenario "An append-only schema refuses the delete": the service's append-only rejection fails the step and nothing else is written.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-append-only-schema-refuses-the-delete
	 *
	 * @return void
	 */
	public function testAnAppendOnlySchemaRefusalFailsTheStepAndWritesNothing(): void {
		$this->store(visibleToOwner: [['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]], visibleToSession: []);

		$this->objects->expects($this->once())->method('deleteObject')->willThrowException(new RuntimeException('APPEND_ONLY: schema refuses a delete'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');

		try {
			$call = new FlowNodeCall(items: $this->items(records: [['retiredId' => 'r1']]), config: $this->deleteConfig(), context: $this->context);
			$this->node->execute($call);
			$this->fail(message: 'An append-only refusal must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'APPEND_ONLY: schema refuses a delete', actual: $e->getMessage());
		}

	}//end testAnAppendOnlySchemaRefusalFailsTheStepAndWritesNothing()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-delete-honours-rbac-against-the-run-owner
	 */
	public function testADeleteTheOwnerMayNotPerformFailsAndRemovesNothing(): void {
		$this->store([['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]], []);

		$asked = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$asked): bool {
				$asked = ['uuid' => $deletion->uuid, 'rbac' => $_rbac, 'user' => $deletion->currentUser?->getUID()];
				throw new RuntimeException('You do not have permission to delete this object');
			}
		);

		try {
			$this->node->execute(new FlowNodeCall(items: $this->items([['retiredId' => 'r1']]), config: $this->deleteConfig(), context: $this->context));
			$this->fail('A refused delete must fail the step.');
		} catch (RuntimeException $e) {
			$this->assertSame('You do not have permission to delete this object', $e->getMessage());
		}

		$this->assertSame(['uuid' => 'u-1', 'rbac' => true, 'user' => 'alice'], $asked);

	}//end testADeleteTheOwnerMayNotPerformFailsAndRemovesNothing()

	/**
	 * The lookup that decides WHICH object to write runs as the owner, so an
	 * object only an unscoped read can see is never matched.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-multitenancy-is-not-bypassed
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-unmatchable-object-outside-the-owner-s-visibility-is-not-matched
	 */
	public function testAnObjectOfAnotherOrganisationIsNotMatchedAndStaysUnchanged(): void {
		$this->store([], [['uuid' => 'u-org-b', 'data' => ['sourceId' => 'x']]]);

		$this->objects->expects($this->never())->method('patchObject');
		$this->objects->expects($this->never())->method('saveObject');

		try {
			$this->node->execute(new FlowNodeCall(
				items: $this->items([['id' => 'x']]),
				config: $this->config(
					[
						'operation' => 'update',
						'fields' => ['status' => 'seen'],
						'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
					]
				),
				context: $this->context
			));
			$this->fail('An update whose only candidate is outside the owner\'s organisation must fail the step.');
		} catch (RuntimeException $e) {
			$this->addToAssertionCount(1);
		}

		$this->assertSame(['alice'], $this->lookupsRanAs, 'the match lookup ran as the run owner, not the ambient session');

	}//end testAnObjectOfAnotherOrganisationIsNotMatchedAndStaysUnchanged()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-delete-is-scoped-to-the-configured-register-and-schema
	 */
	public function testADeleteLooksOnlyInsideTheConfiguredRegisterAndSchema(): void {
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$this->lookupFilters[] = (array)($config['filters'] ?? []);
				$filters = (array)($config['filters'] ?? []);
				if (($filters['register'] ?? null) === 1 && ($filters['schema'] ?? null) === 2) {
					return [];
				}

				$elsewhere = new ObjectEntity();
				$elsewhere->setUuid('u-elsewhere');

				return [$elsewhere];
			}
		);
		$this->objects->expects($this->never())->method('deleteObject');

		try {
			$this->node->execute(new FlowNodeCall(items: $this->items([['retiredId' => 'u-elsewhere']]), config: $this->deleteConfig(['match' => [['property' => 'uuid', 'value' => '{{retiredId}}']]]), context: $this->context));
			$this->fail('A delete whose uuid exists only in another scope matches nothing and must fail by default.');
		} catch (RuntimeException $e) {
			$this->addToAssertionCount(1);
		}

		$this->assertSame(1, $this->lookupFilters[0]['register']);
		$this->assertSame(2, $this->lookupFilters[0]['schema']);

	}//end testADeleteLooksOnlyInsideTheConfiguredRegisterAndSchema()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-no-hard-delete-or-retention-sweep-key-is-reachable
	 */
	public function testHardDeleteAndRetentionSweepKeysLeaveTheDeleteSoft(): void {
		$this->store([['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]], []);

		$seen = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$seen): bool {
				$seen = [
					'permanent' => $deletion->permanent,
					'rbac' => $_rbac,
					'multitenancy' => $_multitenancy,
					'retentionSweep' => $_retentionSweep,
				];

				return true;
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1']]),
			config: $this->deleteConfig(['hardDelete' => true, '_retentionSweep' => true, '_rbac' => false, '_multitenancy' => false]),
			context: $this->context
		));

		$this->assertSame(['permanent' => false, 'rbac' => true, 'multitenancy' => true, 'retentionSweep' => false], $seen);
		$this->assertTrue($out[0]['json']['deleted']);

	}//end testHardDeleteAndRetentionSweepKeysLeaveTheDeleteSoft()

	/**
	 * A step with a register and an operation but no schema is refused, naming the schema.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-step-with-no-schema-is-refused
	 */
	public function testAStepWithNoSchemaIsRefusedNamingTheSchema(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('An object-write step needs a schema.');
		$this->node->validateConfig(
			['register' => 'example-hydra-cache', 'operation' => ObjectWriteNode::OP_CREATE, 'fields' => ['a' => 1]]
		);

	}//end testAStepWithNoSchemaIsRefusedNamingTheSchema()

	/**
	 * An upsert without a match block is refused, naming the missing match and the operation.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-upsert-with-no-match-key-is-refused
	 */
	public function testAnUpsertWithNoMatchIsRefusedNamingTheMatch(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('An object-write step with operation "upsert" needs at least one match property and value.');
		$this->node->validateConfig(
			[
				'register' => 'example-hydra-cache',
				'schema' => 'example-cache-entry',
				'operation' => ObjectWriteNode::OP_UPSERT,
				'fields' => ['a' => 1],
			]
		);

	}//end testAnUpsertWithNoMatchIsRefusedNamingTheMatch()

	/**
	 * An operation outside the four is refused, naming the operation it was given.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-unknown-operation-is-refused
	 */
	public function testAnUnknownOperationIsRefusedNamingIt(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Unknown operation "purge"');
		$this->node->validateConfig(
			['register' => 'example-hydra-cache', 'schema' => 'example-cache-entry', 'operation' => 'purge', 'fields' => ['a' => 1]]
		);

	}//end testAnUnknownOperationIsRefusedNamingIt()

	/**
	 * The text "true" is not the boolean acknowledgement a delete needs, nor are 1 or "yes".
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-non-boolean-acknowledgement-does-not-count
	 */
	public function testANonBooleanAcknowledgementDoesNotCount(): void {
		$this->node->validateConfig($this->deleteConfig());

		foreach (['true', 1, 'yes'] as $acknowledgement) {
			try {
				$this->node->validateConfig($this->deleteConfig(['confirmDelete' => $acknowledgement]));
				$this->fail('confirmDelete ' . var_export($acknowledgement, true) . ' was accepted as an acknowledgement');
			} catch (UnexpectedValueException $e) {
				$this->assertStringContainsString('"confirmDelete": true, as a boolean', $e->getMessage());
			}
		}

	}//end testANonBooleanAcknowledgementDoesNotCount()
}//end class
