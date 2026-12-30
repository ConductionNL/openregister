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
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

/**
 * Unit coverage for the `openregister.object-write` node.
 */
class ObjectWriteNodeTest extends TestCase {

	/** @var MockObject&ObjectService */
	private $objects;

	/** @var MockObject&IUserManager */
	private $userManager;

	/** @var MockObject&IAppConfig */
	private $appConfig;

	private ObjectWriteNode $node;

	private Register $register;

	private Schema $schema;

	/** @var array<int, string> */
	private array $registerContext = ['runAs' => 'alice'];

	protected function setUp(): void {
		parent::setUp();

		$this->register = new Register();
		$this->register->setId(1);
		$this->register->setSlug('example-hydra-cache');

		$this->schema = new Schema();
		$this->schema->setId(2);
		$this->schema->setSlug('example-cache-entry');

		$this->objects = $this->createMock(ObjectService::class);
		// `runAs()` scopes the acting user around a read. The double must RUN
		// the callable, or every lookup silently returns null and the node
		// reports "matched nothing" for reasons that have nothing to do with
		// the test.
		$this->objects->method('runAs')->willReturnCallback(
			static fn (IUser $user, callable $operation) => $operation()
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($this->register);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($this->schema);
		$schemas->method('find')->willReturn($this->schema);

		$this->userManager = $this->createMock(IUserManager::class);
		$this->userManager->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				// `dormant` exists but is disabled — an offboarded account. It
				// must be told apart from `alice` (enabled) and from an unknown
				// uid (null); all three reach the resolver and only one may write.
				if (in_array($uid, ['alice', 'dormant'], true) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn($uid === 'alice');

				return $user;
			}
		);

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueInt')->willReturnCallback(
			static fn (string $app, string $key, int $default = 0): int => $default
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []): string {
				if ($parameters === []) {
					return $text;
				}

				return vsprintf(str_replace(['%s', '%1$s', '%2$s'], ['%s', '%1$s', '%2$s'], $text), $parameters);
			}
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(
			static fn (string $app, string $file): string => '/' . $app . '/img/' . $file
		);

		$this->node = new ObjectWriteNode(
			new ObjectWriteStores($this->objects, $registers, $schemas),
			new ObjectWritePlatform($this->userManager, $this->appConfig),
			new FlowNodePresentation($l10n, $urls)
		);

	}//end setUp()

	/**
	 * @param array<int, array<string, mixed>> $records
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function items(array $records): array {
		return array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
	}//end items()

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
				'fields' => ['title' => 'literal'],
			],
			$overrides
		);

	}//end config()

	private function entity(string $uuid, array $data = []): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	// ── Palette metadata (REQ-OWN-001) ──────────────────────────────────

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-node-appears-in-the-palette
	 */
	public function testTheNodeIdentifiesItselfForThePalette(): void {
		$this->assertSame('openregister.object-write', $this->node->getId());
		$this->assertNotSame('', $this->node->getDisplayName());
		$this->assertNotSame('', $this->node->getDescription());
		$this->assertNotSame('', $this->node->getIcon());

	}//end testTheNodeIdentifiesItselfForThePalette()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-node-is-offered-in-the-user-scope
	 */
	public function testTheNodeIsOfferedInBothScopes(): void {
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_USER));
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_ADMIN));

	}//end testTheNodeIsOfferedInBothScopes()

	// ── validateConfig (REQ-OWN-009, REQ-OWN-012, REQ-OWN-015) ──────────

	/**
	 *
	 * @param array<string, mixed> $config
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-step-with-no-schema-is-refused
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-upsert-with-no-match-key-is-refused
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-unknown-operation-is-refused
	 */
	#[DataProvider('unusableConfigurations')]
	public function testAnUnusableConfigurationIsRefused(array $config, string $because): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($config);
		$this->fail($because);

	}//end testAnUnusableConfigurationIsRefused()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function unusableConfigurations(): array {
		$match = [['property' => 'sourceId', 'value' => '{{id}}']];

		return [
			'no register' => [['schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1]], 'register is mandatory'],
			'no schema' => [['register' => 'r', 'operation' => 'create', 'fields' => ['a' => 1]], 'schema is mandatory'],
			'no operation' => [['register' => 'r', 'schema' => 's', 'fields' => ['a' => 1]], 'operation is mandatory'],
			'unknown operation' => [['register' => 'r', 'schema' => 's', 'operation' => 'purge', 'fields' => ['a' => 1]], 'purge is not an operation'],
			'update with no match' => [['register' => 'r', 'schema' => 's', 'operation' => 'update', 'fields' => ['a' => 1]], 'an update needs a match'],
			'upsert with no match' => [['register' => 'r', 'schema' => 's', 'operation' => 'upsert', 'fields' => ['a' => 1]], 'an upsert needs a match'],
			'delete with no match' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'confirmDelete' => true], 'a delete needs a match'],
			'empty match block' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'confirmDelete' => true, 'match' => []], 'an empty match is not a match'],
			'match without value' => [['register' => 'r', 'schema' => 's', 'operation' => 'update', 'fields' => ['a' => 1], 'match' => [['property' => 'x']]], 'a pair needs a value'],
			'match without prop' => [['register' => 'r', 'schema' => 's', 'operation' => 'update', 'fields' => ['a' => 1], 'match' => [['value' => 'x']]], 'a pair needs a property'],
			'no fields on create' => [['register' => 'r', 'schema' => 's', 'operation' => 'create'], 'a write needs fields'],
			'empty fields' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => []], 'a write needs fields'],
			'fields on delete' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'confirmDelete' => true, 'match' => $match, 'fields' => ['a' => 1]], 'fields mean nothing for a delete'],
			'replace on delete' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'confirmDelete' => true, 'match' => $match, 'replace' => false], 'replace means nothing for a delete'],
			'replace on create' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'replace' => true], 'replace means nothing for a create'],
			'delete unconfirmed' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'match' => $match], 'a delete needs confirmDelete'],
			'delete confirm false' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'match' => $match, 'confirmDelete' => false], 'false is not an acknowledgement'],
			'delete confirm string' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'match' => $match, 'confirmDelete' => 'true'], 'the string "true" is not boolean true'],
			'delete confirm one' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'match' => $match, 'confirmDelete' => 1], '1 is not boolean true'],
			'permanent string' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'match' => $match, 'confirmDelete' => true, 'permanent' => 'true'], 'the string "true" is truthy, and destruction is not something to reach by paste'],
			'permanent one' => [['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'match' => $match, 'confirmDelete' => true, 'permanent' => 1], '1 is not boolean true'],
			'permanent on create' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'permanent' => true], 'permanent only qualifies a delete'],
			'permanent on update' => [['register' => 'r', 'schema' => 's', 'operation' => 'update', 'match' => $match, 'fields' => ['a' => 1], 'permanent' => true], 'permanent only qualifies a delete'],
			'maxWrites zero' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'maxWrites' => 0], 'a cap of zero is not a cap'],
			'maxWrites negative' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'maxWrites' => -1], 'a negative cap is not a cap'],
			'maxWrites string' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'maxWrites' => '10'], 'a cap must be a whole number'],
			'bad onMissing' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'onMissing' => 'blank'], 'onMissing is omit or fail'],
			'bad onNoMatch' => [['register' => 'r', 'schema' => 's', 'operation' => 'create', 'fields' => ['a' => 1], 'onNoMatch' => 'insert'], 'onNoMatch is error or skip'],
		];

	}//end unusableConfigurations()

	public function testAWorkableConfigurationValidatesForEveryOperation(): void {
		$match = [['property' => 'sourceId', 'value' => '{{id}}']];

		$this->node->validateConfig($this->config());
		$this->node->validateConfig($this->config(['operation' => 'update', 'match' => $match]));
		$this->node->validateConfig($this->config(['operation' => 'upsert', 'match' => $match, 'maxWrites' => 5000]));
		$this->node->validateConfig(
			[
				'register' => 'r',
				'schema' => 's',
				'operation' => 'delete',
				'confirmDelete' => true,
				'onNoMatch' => 'skip',
				'match' => $match,
			]
		);

		$this->addToAssertionCount(4);

	}//end testAWorkableConfigurationValidatesForEveryOperation()

	// ── Fail closed on an ownerless run (REQ-OWN-004) ───────────────────

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-run-with-no-owner-refuses-to-write
	 */
	public function testARunWithNoOwnerWritesNothing(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');
		$this->objects->expects($this->never())->method('deleteObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/runAs/');

		$this->node->execute(new FlowNodeCall(items: $this->items([['id' => 'a']]), config: $this->config(), context: ['runAs' => null]));

	}//end testARunWithNoOwnerWritesNothing()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-configured-owner-cannot-substitute-for-the-run-owner
	 */
	public function testAnOwnerNamedInTheConfigurationCannotSubstituteForTheRunOwner(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'a']]),
			config: $this->config(['user' => 'alice', 'owner' => 'alice']),
			context: []
		));

	}//end testAnOwnerNamedInTheConfigurationCannotSubstituteForTheRunOwner()

	public function testAnUnknownOwnerAccountAlsoFailsClosed(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(items: $this->items([['id' => 'a']]), config: $this->config(), context: ['runAs' => 'nobody']));

	}//end testAnUnknownOwnerAccountAlsoFailsClosed()

	/**
	 * A DISABLED account is refused, even though it resolves.
	 *
	 * The write side matters more than the read side here: a run resumed weeks
	 * after its acting identity was offboarded would otherwise CREATE records
	 * attributed to that person. Disabling an account is how a departure is
	 * normally processed, and `IUserManager::get()` returns a disabled user
	 * happily, so an existence check alone misses the ordinary case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function testADisabledActingIdentityFailsClosed(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/"dormant".*disabled/');

		$this->node->execute(new FlowNodeCall(items: $this->items([['id' => 'a']]), config: $this->config(), context: ['runAs' => 'dormant']));

	}//end testADisabledActingIdentityFailsClosed()

	// ── Create, attribution and output shape (REQ-OWN-002/003/007) ──────

	/**
	 * A create under `onConflict: fail` asks the save to refuse an identifier
	 * that is already taken; by default a create may overwrite.
	 *
	 * @return void
	 */
	public function testACreateAsksTheSaveToRefuseATakenIdentifierOnlyUnderOnConflictFail(): void {
		$this->assertTrue(property_exists(SavePolicy::class, 'failIfExists'), 'saveObject() takes failIfExists');
		$flags = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$flags): ObjectEntity {
				$flags[] = $options->policy->failIfExists;
				return $this->entity('uuid-' . count($flags), []);
			}
		);

		$this->node->execute(new FlowNodeCall(items: $this->items([['name' => 'a']]), config: $this->config(['onConflict' => 'fail', 'fields' => ['title' => '{{name}}']]), context: $this->registerContext));
		$this->node->execute(new FlowNodeCall(items: $this->items([['name' => 'b']]), config: $this->config(['fields' => ['title' => '{{name}}']]), context: $this->registerContext));

		$this->assertSame([true, false], $flags);

	}//end testACreateAsksTheSaveToRefuseATakenIdentifierOnlyUnderOnConflictFail()


	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-each-item-produces-one-write
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-write-is-attributed-to-the-run-owner
	 */
	public function testEachItemProducesOneAttributedCreate(): void {
		$seen = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ObjectEntity {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$silent = $options->policy->silent;
				$currentUser = $options->actor->currentUser;
				$seen[] = [
					'object' => $object,
					'register' => $register,
					'schema' => $schema,
					'currentUser' => $currentUser,
					'rbac' => $_rbac,
					'silent' => $silent,
				];

				return $this->entity('uuid-' . count($seen), $object);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['name' => 'a'], ['name' => 'b'], ['name' => 'c']]),
			config: $this->config(['fields' => ['title' => '{{name}}']]),
			context: $this->registerContext
		));

		$this->assertCount(3, $seen, 'three items, three writes');
		$this->assertCount(3, $out, 'three items, three output items');

		foreach ($seen as $call) {
			$this->assertSame($this->register, $call['register']);
			$this->assertSame($this->schema, $call['schema']);
			$this->assertInstanceOf(IUser::class, $call['currentUser']);
			$this->assertSame('alice', $call['currentUser']->getUID());
			$this->assertTrue($call['rbac'], 'RBAC is never bypassed by the node');
			$this->assertFalse($call['silent'], 'the audit trail is never suppressed');
		}

		$this->assertSame(['a', 'b', 'c'], array_column(array_column($seen, 'object'), 'title'));

		// The output carries the saved object plus its identifiers.
		$this->assertSame('uuid-1', $out[0]['json']['uuid']);
		$this->assertSame('a', $out[0]['json']['title']);
		$this->assertSame('example-hydra-cache', $out[0]['json']['register']);
		$this->assertSame('example-cache-entry', $out[0]['json']['schema']);

		// Provenance survives.
		$this->assertSame(['item' => 0], $out[0]['pairedItem']);
		$this->assertSame(['item' => 2], $out[2]['pairedItem']);

	}//end testEachItemProducesOneAttributedCreate()

	public function testBypassKeysInTheConfigurationAreNeverForwarded(): void {
		$seen = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ObjectEntity {
				$silent = $options->policy->silent;
				$seen = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy, 'silent' => $silent];

				return $this->entity('uuid-1', $object);
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['name' => 'a']]),
			config: $this->config(
				[
					'_rbac' => false,
					'_multitenancy' => false,
					'silent' => true,
					'_retentionSweep' => true,
					'hardDelete' => true,
				]
			),
			context: $this->registerContext
		));

		$this->assertSame(['rbac' => true, 'multitenancy' => true, 'silent' => false], $seen);

	}//end testBypassKeysInTheConfigurationAreNeverForwarded()

	public function testBinaryAttachmentsSurviveTheWrite(): void {
		$this->objects->method('saveObject')->willReturn($this->entity('uuid-1', ['title' => 'a']));

		$item = FlowItems::item(json: ['name' => 'a'], options: new FlowItemOptions(binary: ['file' => ['mimeType' => 'text/plain']]));
		$out = $this->node->execute(new FlowNodeCall(items: [$item], config: $this->config(), context: $this->registerContext));

		$this->assertSame(['file' => ['mimeType' => 'text/plain']], $out[0]['binary']);

	}//end testBinaryAttachmentsSurviveTheWrite()

	public function testNoItemsInMeansNoWrites(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->assertSame([], $this->node->execute(new FlowNodeCall(items: [], config: $this->config(), context: $this->registerContext)));

	}//end testNoItemsInMeansNoWrites()

	// ── Templating (REQ-OWN-006, REQ-OWN-011) ───────────────────────────

	/**
	 * @return array<string, mixed> The payload the node would have written.
	 */
	private function payloadFor(array $fields, array $json, array $extraConfig = []): array {
		$payload = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$payload): ObjectEntity {
				$payload = $object;

				return $this->entity('uuid-1', []);
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([$json]),
			config: $this->config(array_merge(['fields' => $fields], $extraConfig)),
			context: $this->registerContext
		));

		return (array)$payload;
	}//end payloadFor()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-field-values-are-templated-from-the-item-req-own-006
	 */
	public function testADottedPathIsSubstituted(): void {
		$payload = $this->payloadFor(['title' => '{{contact.name}}'], ['contact' => ['name' => 'Alpha']]);

		$this->assertSame('Alpha', $payload['title']);

	}//end testADottedPathIsSubstituted()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-field-values-are-templated-from-the-item-req-own-006
	 */
	public function testAWholeValueTemplateKeepsItsType(): void {
		$payload = $this->payloadFor(
			['tags' => '{{tags}}', 'count' => '{{count}}', 'flag' => '{{flag}}'],
			['tags' => ['a', 'b'], 'count' => 7, 'flag' => false]
		);

		$this->assertSame(['a', 'b'], $payload['tags'], 'an array stays an array');
		$this->assertSame(7, $payload['count'], 'a number stays a number');
		$this->assertFalse($payload['flag'], 'a boolean stays a boolean');

	}//end testAWholeValueTemplateKeepsItsType()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-field-values-are-templated-from-the-item-req-own-006
	 */
	public function testALiteralValueIsPassedThrough(): void {
		$payload = $this->payloadFor(
			['source' => 'hydra-console', 'weight' => 3, 'nested' => ['a' => 1], 'cleared' => null],
			[]
		);

		$this->assertSame('hydra-console', $payload['source']);
		$this->assertSame(3, $payload['weight']);
		$this->assertSame(['a' => 1], $payload['nested']);
		$this->assertArrayHasKey('cleared', $payload, 'an authored literal null is how a property is cleared');
		$this->assertNull($payload['cleared']);

	}//end testALiteralValueIsPassedThrough()

	public function testAnInlineTemplateStringifiesAroundItsLiteralText(): void {
		$payload = $this->payloadFor(['label' => 'run {{id}} of {{total}}'], ['id' => 4, 'total' => 9]);

		$this->assertSame('run 4 of 9', $payload['label']);

	}//end testAnInlineTemplateStringifiesAroundItsLiteralText()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-unresolved-placeholder-does-not-become-an-empty-string
	 */
	public function testAnUnresolvedPlaceholderOmitsTheKeyAndIsNeverAnEmptyString(): void {
		$payload = $this->payloadFor(['title' => '{{missing.path}}', 'kept' => 'yes'], ['other' => 1]);

		$this->assertArrayNotHasKey('title', $payload);
		$this->assertNotSame('', ($payload['title'] ?? null));
		$this->assertSame('yes', $payload['kept'], 'the rest of the mapping still writes');

	}//end testAnUnresolvedPlaceholderOmitsTheKeyAndIsNeverAnEmptyString()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-empty-nested-object-is-omitted-rather-than-sent
	 */
	public function testAPathResolvingToNullOrAnEmptyArrayIsOmittedRatherThanSent(): void {
		$payload = $this->payloadFor(
			['nested' => '{{nested}}', 'empty' => '{{empty}}'],
			['nested' => null, 'empty' => []]
		);

		$this->assertArrayNotHasKey('nested', $payload, 'neither {} nor null is sent for a nested object property');
		$this->assertArrayNotHasKey('empty', $payload);

	}//end testAPathResolvingToNullOrAnEmptyArrayIsOmittedRatherThanSent()

	public function testOnMissingFailFailsTheItemInsteadOfOmitting(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['other' => 1]]),
			config: $this->config(['fields' => ['title' => '{{missing.path}}'], 'onMissing' => 'fail']),
			context: $this->registerContext
		));

	}//end testOnMissingFailFailsTheItemInsteadOfOmitting()

	// ── Composite matching (REQ-OWN-014) ────────────────────────────────

	/**
	 * Wire `findAll()` to return whichever entities the filters select from a
	 * small in-memory table, so the ANDing is exercised rather than asserted.
	 *
	 * @param array<int, array{uuid: string, data: array<string, mixed>}> $table
	 */
	private function tableOf(array $table): void {
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = []) use ($table): array {
				$filters = (array)($config['filters'] ?? []);
				unset($filters['register'], $filters['schema']);

				$hits = [];
				foreach ($table as $row) {
					foreach ($filters as $property => $value) {
						if (($row['data'][$property] ?? null) !== $value) {
							continue 2;
						}
					}

					$hits[] = $this->entity($row['uuid'], $row['data']);
				}

				return $hits;
			}
		);

	}//end tableOf()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-two-pairs-narrow-to-one-object
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-pairs-are-anded-not-ored
	 */
	public function testTwoPairsAreAndedAndNarrowToOneObject(): void {
		$this->tableOf(
			[
				['uuid' => 'u-nl', 'data' => ['sourceId' => 's1', 'tenant' => 'nl']],
				['uuid' => 'u-be', 'data' => ['sourceId' => 's1', 'tenant' => 'be']],
			]
		);

		$patched = null;
		$this->objects->method('patchObject')->willReturnCallback(
			function (ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true) use (&$patched): ObjectEntity {
				$objectId = $patch->objectId;
				$patched = $objectId;

				return $this->entity($objectId, []);
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['tenant' => 'be']]),
			config: $this->config(
				[
					'operation' => 'update',
					'fields' => ['status' => 'seen'],
					'match' => [
						['property' => 'sourceId', 'value' => 's1'],
						['property' => 'tenant', 'value' => '{{tenant}}'],
					],
				]
			),
			context: $this->registerContext
		));

		$this->assertSame('u-be', $patched, 'pairs are ANDed, never ORed');

	}//end testTwoPairsAreAndedAndNarrowToOneObject()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-ambiguous-composite-match-fails
	 */
	public function testAnAmbiguousMatchFailsNamingTheCountAndWritesNothing(): void {
		$this->tableOf(
			[
				['uuid' => 'u-1', 'data' => ['sourceId' => 's1']],
				['uuid' => 'u-2', 'data' => ['sourceId' => 's1']],
				['uuid' => 'u-3', 'data' => ['sourceId' => 's1']],
			]
		);

		$this->objects->expects($this->never())->method('patchObject');
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/\b3\b/');

		$this->node->execute(new FlowNodeCall(
			items: $this->items([[]]),
			config: $this->config(
				[
					'operation' => 'update',
					'fields' => ['status' => 'seen'],
					'match' => [['property' => 'sourceId', 'value' => 's1']],
				]
			),
			context: $this->registerContext
		));

	}//end testAnAmbiguousMatchFailsNamingTheCountAndWritesNothing()

	public function testAnUpdateThatMatchesNothingIsAnErrorNotASilentInsert(): void {
		$this->tableOf([]);

		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([[]]),
			config: $this->config(
				[
					'operation' => 'update',
					'fields' => ['status' => 'seen'],
					'match' => [['property' => 'sourceId', 'value' => 's1']],
				]
			),
			context: $this->registerContext
		));

	}//end testAnUpdateThatMatchesNothingIsAnErrorNotASilentInsert()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-written-payloads-follow-the-normal-schema-validation-rules-req-own-011
	 */
	public function testAnUnresolvedPlaceholderInAMatchValueAlwaysFailsTheItem(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 's1']]]);

		$this->objects->expects($this->never())->method('patchObject');

		$this->expectException(RuntimeException::class);

		// `onMissing` is the default `omit`; a match key is still never omitted,
		// because omitting one widens the match rather than narrowing it.
		$this->node->execute(new FlowNodeCall(
			items: $this->items([['sourceId' => 's1']]),
			config: $this->config(
				[
					'operation' => 'update',
					'fields' => ['status' => 'seen'],
					'match' => [
						['property' => 'sourceId', 'value' => '{{sourceId}}'],
						['property' => 'tenant', 'value' => '{{missing.tenant}}'],
					],
				]
			),
			context: $this->registerContext
		));

	}//end testAnUnresolvedPlaceholderInAMatchValueAlwaysFailsTheItem()

	// ── Upsert and replace (REQ-OWN-002, REQ-OWN-005) ───────────────────

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-the-node-writes-one-object-per-item-req-own-002
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-upsert-inserts-when-nothing-matches
	 */
	public function testUpsertInsertsWhenNothingMatches(): void {
		$this->tableOf([]);
		$this->objects->expects($this->never())->method('patchObject');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->entity('new', []));

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'x']]),
			config: $this->config(
				[
					'operation' => 'upsert',
					'fields' => ['sourceId' => '{{id}}'],
					'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
				]
			),
			context: $this->registerContext
		));

		$this->assertCount(1, $out);

	}//end testUpsertInsertsWhenNothingMatches()

	/**
	 * The uuid the single saveObject() call of one upsert inserted under.
	 *
	 * @param array<string, mixed> $record The item's record.
	 * @param array<int, array<string, mixed>> $match The match pairs.
	 *
	 * @return string|null The uuid passed in the save options.
	 */
	private function upsertInsertUuidFor(array $record, array $match): ?string {
		$this->tableOf([]);
		$seen = 'unset';
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ObjectEntity {
				$seen = $options->uuid;

				return $this->entity((string)($options->uuid ?? 'new'), []);
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([$record]),
			config: $this->config(['operation' => 'upsert', 'fields' => ['title' => 'x'], 'match' => $match]),
			context: $this->registerContext
		));

		return $seen;

	}//end upsertInsertUuidFor()

	/**
	 * The insert half of an upsert matched on the uuid creates the object under
	 * that uuid, so a caller that decided it beforehand (a synchronization that
	 * records it in a contract before the write) finds the object back.
	 */
	public function testAnUpsertOnAUuidInsertsUnderThatUuid(): void {
		$uuid = '0b8d6c1e-5f0a-4b7e-9c2d-3e4f5a6b7c8d';

		$this->assertSame($uuid, $this->upsertInsertUuidFor(['target' => $uuid], [['property' => 'uuid', 'value' => '{{target}}']]));

	}//end testAnUpsertOnAUuidInsertsUnderThatUuid()

	public function testAnUpsertOnSelfUuidInsertsUnderThatUuid(): void {
		$uuid = '0b8d6c1e-5f0a-4b7e-9c2d-3e4f5a6b7c8d';

		$this->assertSame($uuid, $this->upsertInsertUuidFor(['target' => $uuid], [['property' => '@self.uuid', 'value' => '{{target}}']]));

	}//end testAnUpsertOnSelfUuidInsertsUnderThatUuid()

	public function testAnUpsertOnANonUuidValueLeavesTheUuidToSaveObject(): void {
		$this->assertNull($this->upsertInsertUuidFor(['target' => 'not-a-uuid'], [['property' => 'uuid', 'value' => '{{target}}']]));

	}//end testAnUpsertOnANonUuidValueLeavesTheUuidToSaveObject()

	public function testAnUpsertOnAnyOtherPropertyLeavesTheUuidToSaveObject(): void {
		$this->assertNull($this->upsertInsertUuidFor(['id' => 'x'], [['property' => 'sourceId', 'value' => '{{id}}']]));

	}//end testAnUpsertOnAnyOtherPropertyLeavesTheUuidToSaveObject()

	public function testACreateLeavesTheUuidToSaveObject(): void {
		$seen = 'unset';
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ObjectEntity {
				$seen = $options->uuid;

				return $this->entity('new', []);
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['target' => '0b8d6c1e-5f0a-4b7e-9c2d-3e4f5a6b7c8d']]),
			config: $this->config(['fields' => ['title' => '{{target}}']]),
			context: $this->registerContext
		));

		$this->assertNull($seen);

	}//end testACreateLeavesTheUuidToSaveObject()

	// ── onError: continue isolates a failing item ───────────────────────

	/**
	 * Under the step's `onError: continue` one object that cannot be written
	 * does not fail the step: it carries the reason, the next item is written,
	 * and the step report counts it under `failed`.
	 */
	public function testUnderContinueOneFailingItemDoesNotStopTheOthers(): void {
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				if (($object['title'] ?? '') === 'bad') {
					throw new RuntimeException('Incorrect datetime value');
				}

				return $this->entity('ok-uuid', ['title' => 'good']);
			}
		);

		$report = new FlowStepReport();
		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['t' => 'bad'], ['t' => 'good']]),
			config: $this->config(['fields' => ['title' => '{{t}}'], 'output' => 'written']),
			context: $this->registerContext + ['stepOnError' => 'continue', FlowStepReport::CONTEXT_KEY => $report]
		));

		$this->assertCount(2, $out);
		$this->assertSame('Incorrect datetime value', $out[0]['json'][ObjectWriteNode::ITEM_ERROR_KEY]['message']);
		$this->assertSame('bad', $out[0]['json']['t']);
		$this->assertArrayNotHasKey('written', $out[0]['json']);
		$this->assertSame(['item' => 0], $out[0][FlowItems::PAIRED_ITEM]);
		$this->assertSame('ok-uuid', $out[1]['json']['written']['uuid']);
		$this->assertArrayNotHasKey(ObjectWriteNode::ITEM_ERROR_KEY, $out[1]['json']);

		$taken = $report->take();
		$this->assertSame(1, $taken['write']['created']['count']);
		$this->assertSame(
			['count' => 1, 'items' => [['item' => 0, 'reason' => 'Incorrect datetime value']]],
			$taken['write']['failed']
		);

	}//end testUnderContinueOneFailingItemDoesNotStopTheOthers()

	/**
	 * An update that matches nothing is a per-item failure too: under
	 * `continue` it is reported on the item, not thrown.
	 */
	public function testUnderContinueAnUnmatchedUpdateIsReportedOnTheItem(): void {
		$this->tableOf([]);
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->never())->method('patchObject');

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'x']]),
			config: $this->config(
				[
					'operation' => 'update',
					'fields' => ['sourceId' => '{{id}}'],
					'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
				]
			),
			context: $this->registerContext + ['stepOnError' => 'continue']
		));

		$this->assertStringContainsString('matched no object', $out[0]['json'][ObjectWriteNode::ITEM_ERROR_KEY]['message']);

	}//end testUnderContinueAnUnmatchedUpdateIsReportedOnTheItem()

	public function testWithoutContinueAFailingItemStillFailsTheStep(): void {
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('Incorrect datetime value'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Incorrect datetime value');
		$this->node->execute(new FlowNodeCall(
			items: $this->items([['t' => 'bad']]),
			config: $this->config(['fields' => ['title' => '{{t}}']]),
			context: $this->registerContext + ['stepOnError' => 'stop']
		));

	}//end testWithoutContinueAFailingItemStillFailsTheStep()

	/**
	 * The write cap is not a per-item failure: exceeding it fails the step
	 * under `continue` as well.
	 */
	public function testUnderContinueTheWriteCapStillFailsTheStep(): void {
		$this->objects->method('saveObject')->willReturn($this->entity('u', []));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('write cap');
		$this->node->execute(new FlowNodeCall(
			items: $this->items([['t' => 'a'], ['t' => 'b']]),
			config: $this->config(['fields' => ['title' => '{{t}}'], 'maxWrites' => 1]),
			context: $this->registerContext + ['stepOnError' => 'continue']
		));

	}//end testUnderContinueTheWriteCapStillFailsTheStep()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-upsert-updates-when-a-match-exists
	 */
	public function testUpsertPatchesWhenAMatchExists(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 'x', 'title' => 'Alpha']]]);

		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->once())
			->method('patchObject')
			->willReturn($this->entity('u-1', ['sourceId' => 'x', 'title' => 'Alpha']));

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'x']]),
			config: $this->config(
				[
					'operation' => 'upsert',
					'fields' => ['sourceId' => '{{id}}'],
					'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
				]
			),
			context: $this->registerContext
		));

	}//end testUpsertPatchesWhenAMatchExists()

	/**
	 * Regression coverage: the per-item write path used to perform the create
	 * or update and tell them apart internally (`$matched === null`) without
	 * ever reporting the split, so a flow run's log carried no way to know how
	 * many objects were created versus updated.
	 */
	public function testAnUpsertBatchReportsItsCreatedAndUpdatedCounts(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 'y', 'title' => 'Alpha']]]);
		$this->objects->method('saveObject')->willReturn($this->entity('u-2', []));
		$this->objects->method('patchObject')->willReturn($this->entity('u-1', ['sourceId' => 'y']));

		$report = new FlowStepReport();

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'x'], ['id' => 'y']]),
			config: $this->config(
				[
					'operation' => 'upsert',
					'fields' => ['sourceId' => '{{id}}'],
					'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
				]
			),
			context: $this->registerContext + [FlowStepReport::CONTEXT_KEY => $report]
		));

		$this->assertSame(
			[
				'write' => [
					'created' => ['count' => 1],
					'updated' => ['count' => 1],
					'deleted' => ['count' => 0],
				],
				'outcomes' => [
					'created' => 1,
					'updated' => 1,
					'unchanged' => 0,
					'kept' => 0,
					'deleted' => 0,
					'skipped' => 0,
					'failed' => 0,
				],
			],
			$report->take()
		);

	}//end testAnUpsertBatchReportsItsCreatedAndUpdatedCounts()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-unmapped-fields-survive-an-update
	 */
	public function testAnUpdateGoesThroughPatchObjectSoUnmappedFieldsSurvive(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 'x', 'title' => 'Alpha']]]);

		$seen = null;
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->method('patchObject')->willReturnCallback(
			function (ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ObjectEntity {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				$currentUser = $patch->currentUser;
				$seen = compact('objectId', 'data', 'register', 'schema', '_rbac', '_multitenancy', 'currentUser');

				return $this->entity($objectId, ['sourceId' => 'x', 'title' => 'Alpha', 'status' => 'seen']);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'x']]),
			config: $this->config(
				[
					'operation' => 'update',
					'fields' => ['status' => 'seen'],
					'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
				]
			),
			context: $this->registerContext
		));

		$this->assertSame('u-1', $seen['objectId']);
		$this->assertSame(['status' => 'seen'], $seen['data'], 'only the mapped fields are sent; the merge is the service\'s job');
		$this->assertSame($this->register, $seen['register']);
		$this->assertSame($this->schema, $seen['schema']);
		$this->assertTrue($seen['_rbac']);
		$this->assertTrue($seen['_multitenancy']);
		$this->assertSame('alice', $seen['currentUser']->getUID());
		$this->assertSame('Alpha', $out[0]['json']['title'], 'the unmapped field is still there');

	}//end testAnUpdateGoesThroughPatchObjectSoUnmappedFieldsSurvive()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-replacement-is-opt-in-and-honoured
	 */
	public function testReplaceTrueBypassesPatchObjectAndGoesThroughSaveObject(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 'x', 'title' => 'Alpha']]]);

		$seenUuid = null;
		$this->objects->expects($this->never())->method('patchObject');
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$seenUuid): ObjectEntity {
				$uuid = $options->uuid;
				$seenUuid = $uuid;

				return $this->entity('u-1', $object);
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['id' => 'x']]),
			config: $this->config(
				[
					'operation' => 'update',
					'replace' => true,
					'fields' => ['status' => 'seen'],
					'match' => [['property' => 'sourceId', 'value' => '{{id}}']],
				]
			),
			context: $this->registerContext
		));

		$this->assertSame('u-1', $seenUuid);

	}//end testReplaceTrueBypassesPatchObjectAndGoesThroughSaveObject()

	// ── Delete and its guards (REQ-OWN-012, REQ-OWN-007) ────────────────

	/**
	 * @return array<string, mixed>
	 */
	private function deleteConfig(array $overrides = []): array {
		return array_merge(
			[
				'register' => 'example-hydra-cache',
				'schema' => 'example-cache-entry',
				'operation' => 'delete',
				'confirmDelete' => true,
				'match' => [['property' => 'sourceId', 'value' => '{{retiredId}}']],
			],
			$overrides
		);

	}//end deleteConfig()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-delete-removes-exactly-the-matched-object
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-delete-reports-what-it-removed
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-delete-is-attributed-to-the-run-owner
	 */
	public function testADeleteRemovesExactlyTheMatchedObjectThroughTheOrdinaryPath(): void {
		$this->tableOf(
			[
				['uuid' => 'u-gone', 'data' => ['sourceId' => 'r1']],
				['uuid' => 'u-stays', 'data' => ['sourceId' => 'r2']],
			]
		);

		$seen = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$seen): bool {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				$currentUser = $deletion->currentUser;
				$seen = compact('uuid', 'register', 'schema', '_rbac', '_multitenancy', '_retentionSweep', 'currentUser');

				return true;
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1']]),
			config: $this->deleteConfig(),
			context: $this->registerContext
		));

		$this->assertSame('u-gone', $seen['uuid']);
		$this->assertSame($this->register, $seen['register'], 'the delete is scoped to one magic table');
		$this->assertSame($this->schema, $seen['schema']);
		$this->assertTrue($seen['_rbac']);
		$this->assertTrue($seen['_multitenancy']);
		$this->assertFalse($seen['_retentionSweep'], 'a flow is not the retention cron');
		$this->assertSame('alice', $seen['currentUser']->getUID(), 'the delete is attributed to the run owner');

		$this->assertSame('u-gone', $out[0]['json']['uuid']);
		$this->assertTrue($out[0]['json']['deleted']);

	}//end testADeleteRemovesExactlyTheMatchedObjectThroughTheOrdinaryPath()

	/**
	 * Review feedback on #4772: a delete batch took the OP_DELETE branch
	 * before writeItems()'s $created/$updated counters, so a run that
	 * deleted N objects logged "created 0, updated 0" with no sign anything
	 * happened at all. Pins that a delete batch now reports its own count.
	 */
	public function testADeleteBatchReportsItsDeletedCount(): void {
		$this->tableOf(
			[
				['uuid' => 'u-gone-1', 'data' => ['sourceId' => 'r1']],
				['uuid' => 'u-gone-2', 'data' => ['sourceId' => 'r2']],
			]
		);
		$this->objects->method('deleteObject')->willReturn(true);

		$report = new FlowStepReport();

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1'], ['retiredId' => 'r2']]),
			config: $this->deleteConfig(),
			context: $this->registerContext + [FlowStepReport::CONTEXT_KEY => $report]
		));

		$this->assertSame(
			[
				'write' => [
					'created' => ['count' => 0],
					'updated' => ['count' => 0],
					'deleted' => ['count' => 2],
				],
				'outcomes' => [
					'created' => 0,
					'updated' => 0,
					'unchanged' => 0,
					'kept' => 0,
					'deleted' => 2,
					'skipped' => 0,
					'failed' => 0,
				],
			],
			$report->take()
		);
	}//end testADeleteBatchReportsItsDeletedCount()

	/**
	 * A delete the service reports as failed is not counted as deleted.
	 *
	 * `deleteObject()` catches an exception inside the delete and returns
	 * `false` instead of throwing. The node used to discard that result and
	 * count the item anyway, so the run log said "deleted 1" for an object
	 * that was still there. Pins that the tally and the output item both
	 * follow the service's answer.
	 *
	 * @return void
	 */
	public function testADeleteTheServiceReportsAsFailedIsNotCountedAsDeleted(): void {
		$this->tableOf(table: [['uuid' => 'u-kept', 'data' => ['sourceId' => 'r1']]]);
		$this->objects->expects($this->once())->method('deleteObject')->willReturn(false);

		$report = new FlowStepReport();

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items(records: [['retiredId' => 'r1']]),
			config: $this->deleteConfig(),
			context: $this->registerContext + [FlowStepReport::CONTEXT_KEY => $report]
		));

		$this->assertFalse(
			$out[0]['json']['deleted'],
			'the output item must not claim a removal that failed'
		);
		$this->assertSame(
			[
				'write' => [
					'created' => ['count' => 0],
					'updated' => ['count' => 0],
					'deleted' => ['count' => 0],
				],
				'outcomes' => [
					'created' => 0,
					'updated' => 0,
					'unchanged' => 0,
					'kept' => 0,
					'deleted' => 0,
					'skipped' => 0,
					'failed' => 1,
				],
				'failures' => [['item' => 0, 'uuid' => 'u-kept', 'error' => '']],
			],
			$report->take()
		);

	}//end testADeleteTheServiceReportsAsFailedIsNotCountedAsDeleted()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-delete-matching-nothing-errors-by-default
	 */
	public function testADeleteMatchingNothingErrorsByDefault(): void {
		$this->tableOf([]);
		$this->objects->expects($this->never())->method('deleteObject');

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(items: $this->items([['retiredId' => 'r1']]), config: $this->deleteConfig(), context: $this->registerContext));

	}//end testADeleteMatchingNothingErrorsByDefault()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-the-saved-object-is-merged-back-into-the-output-item-req-own-007
	 */
	public function testASkippedDeleteIsDistinguishableFromAPerformedOne(): void {
		$this->tableOf([]);
		$this->objects->expects($this->never())->method('deleteObject');

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1']]),
			config: $this->deleteConfig(['onNoMatch' => 'skip']),
			context: $this->registerContext
		));

		$this->assertFalse($out[0]['json']['deleted']);
		$this->assertSame('r1', $out[0]['json']['retiredId'], 'the input record is carried through');

	}//end testASkippedDeleteIsDistinguishableFromAPerformedOne()

	/**
	 * Capture the `permanent` argument the node forwards to the object service.
	 *
	 * @param array<string, mixed> $config The delete configuration under test.
	 *
	 * @return bool|null The forwarded flag, or null when no delete was attempted.
	 */
	private function permanentForwardedBy(array $config): ?bool {
		$this->tableOf([['uuid' => 'u-gone', 'data' => ['sourceId' => 'r1']]]);

		$seen = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$seen): bool {
				$permanent = $deletion->permanent;
				$seen = $permanent;

				return true;
			}
		);

		$this->node->execute(new FlowNodeCall(items: $this->items([['retiredId' => 'r1']]), config: $config, context: $this->registerContext));

		return $seen;

	}//end permanentForwardedBy()

	/**
	 * The tombstone is the default, and it stays the default.
	 *
	 * A soft delete is what makes a mistaken flow recoverable, so a delete that
	 * says nothing about permanence must not get it. This is the arm that makes
	 * the next test mean something: without it, "permanent: true was forwarded"
	 * is satisfied by a node that hardcodes true.
	 *
	 * @return void
	 */
	public function testADeleteIsSoftUnlessTheAuthorSaysOtherwise(): void {
		$this->assertFalse(
			$this->permanentForwardedBy($this->deleteConfig()),
			'a delete with no "permanent" key must tombstone, not destroy'
		);

	}//end testADeleteIsSoftUnlessTheAuthorSaysOtherwise()

	/**
	 * `permanent: true` reaches the service, so a CLAIM can free its identifier.
	 *
	 * The tombstone goes on holding the identifier — the magic table's `_uuid`
	 * unique index carries no `WHERE _deleted IS NULL` predicate — while the
	 * create path looks for its conflict with `includeDeleted: false` and finds
	 * nothing. A row that is a lock, a slot or a lease therefore cannot be
	 * claimed twice, and the second attempt is refused with `already exists`
	 * about an object every read reports as absent (openregister#2459).
	 *
	 * @return void
	 */
	public function testAPermanentDeleteReachesTheServiceSoAClaimCanFreeItsIdentifier(): void {
		$this->assertTrue(
			$this->permanentForwardedBy($this->deleteConfig(['permanent' => true])),
			'"permanent": true must reach deleteObject(), or the identifier stays claimed'
		);

	}//end testAPermanentDeleteReachesTheServiceSoAClaimCanFreeItsIdentifier()

	/**
	 * `permanent: false` is a statement, not a gap, and means the same as absent.
	 *
	 * @return void
	 */
	public function testAnExplicitPermanentFalseIsStillASoftDelete(): void {
		$this->assertFalse(
			$this->permanentForwardedBy($this->deleteConfig(['permanent' => false])),
			'an explicit false must not be read as an opt-in'
		);

	}//end testAnExplicitPermanentFalseIsStillASoftDelete()

	/**
	 * `config.output` on a delete used to be read by nothing.
	 *
	 * `outputJson()` is what honours the key, and it was only ever called on the
	 * non-delete path — `executeDelete()` was never handed the config. So a
	 * delete was the one operation that could not carry its incoming record
	 * forward: everything the item was holding (the issue number, the repo, the
	 * run id) was dropped the moment something was removed.
	 *
	 * @return void
	 */
	public function testADeleteHonoursTheOutputKeyAndKeepsTheIncomingRecord(): void {
		$this->tableOf([['uuid' => 'u-gone', 'data' => ['sourceId' => 'r1']]]);
		$this->objects->method('deleteObject')->willReturn(true);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1', 'issue' => 489]]),
			config: $this->deleteConfig(['output' => 'removed']),
			context: $this->registerContext
		));

		$json = $out[0]['json'];

		$this->assertSame(489, $json['issue'], 'the incoming record survives the delete');
		$this->assertSame('r1', $json['retiredId']);
		$this->assertSame('u-gone', $json['removed']['uuid'], 'the delete record lands under the output key');
		$this->assertTrue($json['removed']['deleted']);

	}//end testADeleteHonoursTheOutputKeyAndKeepsTheIncomingRecord()

	/**
	 * POSITIVE CONTROL — with no `output`, the shape is exactly what it was.
	 *
	 * The fix must not change any flow that does not ask for one.
	 *
	 * @return void
	 */
	public function testADeleteWithoutAnOutputKeyIsUnchanged(): void {
		$this->tableOf([['uuid' => 'u-gone', 'data' => ['sourceId' => 'r1']]]);
		$this->objects->method('deleteObject')->willReturn(true);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1', 'issue' => 489]]),
			config: $this->deleteConfig(),
			context: $this->registerContext
		));

		$json = $out[0]['json'];

		$this->assertSame('u-gone', $json['uuid']);
		$this->assertTrue($json['deleted']);
		$this->assertArrayNotHasKey('issue', $json, 'unchanged: without output, the delete record IS the item');
		$this->assertArrayNotHasKey('removed', $json);

	}//end testADeleteWithoutAnOutputKeyIsUnchanged()

	/**
	 * A SKIPPED delete gets the output key too.
	 *
	 * An output key that exists only on the branch that removed something makes
	 * `{{removed.deleted}}` resolve on some items and not others — a downstream
	 * null with no visible cause.
	 *
	 * @return void
	 */
	public function testASkippedDeleteAlsoCarriesTheOutputKey(): void {
		$this->tableOf([]);
		$this->objects->expects($this->never())->method('deleteObject');

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['retiredId' => 'r1', 'issue' => 489]]),
			config: $this->deleteConfig(['onNoMatch' => 'skip', 'output' => 'removed']),
			context: $this->registerContext
		));

		$json = $out[0]['json'];

		$this->assertFalse($json['deleted'], 'the top-level flag stays where it was');
		$this->assertSame('r1', $json['retiredId']);
		$this->assertFalse($json['removed']['deleted']);

	}//end testASkippedDeleteAlsoCarriesTheOutputKey()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#requirement-deletion-is-offered-and-guarded-req-own-012
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-an-ambiguous-delete-match-fails-rather-than-choosing
	 */
	public function testAnAmbiguousDeleteMatchFailsRatherThanChoosing(): void {
		$this->tableOf(
			[
				['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']],
				['uuid' => 'u-2', 'data' => ['sourceId' => 'r1']],
			]
		);

		$this->objects->expects($this->never())->method('deleteObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/\b2\b/');

		$this->node->execute(new FlowNodeCall(items: $this->items([['retiredId' => 'r1']]), config: $this->deleteConfig(), context: $this->registerContext));

	}//end testAnAmbiguousDeleteMatchFailsRatherThanChoosing()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-failure-never-yields-a-hollow-success
	 */
	public function testAServiceRefusalIsNeverSwallowedIntoAHollowSuccess(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]]);

		$this->objects->method('deleteObject')->willThrowException(
			new RuntimeException('APPEND_ONLY: schema refuses a delete')
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('APPEND_ONLY');

		$this->node->execute(new FlowNodeCall(items: $this->items([['retiredId' => 'r1']]), config: $this->deleteConfig(), context: $this->registerContext));

	}//end testAServiceRefusalIsNeverSwallowedIntoAHollowSuccess()

	// ── The per-step write cap (REQ-OWN-015) ────────────────────────────

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-step-under-the-cap-writes-normally
	 */
	public function testAStepUnderItsCapWritesNormally(): void {
		$this->objects->expects($this->exactly(3))->method('saveObject')->willReturn($this->entity('u', []));

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['n' => 1], ['n' => 2], ['n' => 3]]),
			config: $this->config(['maxWrites' => 10]),
			context: $this->registerContext
		));

		$this->assertCount(3, $out);

	}//end testAStepUnderItsCapWritesNormally()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-exceeding-the-cap-fails-the-step
	 */
	public function testExceedingTheCapFailsNamingTheCapAndTheWritesPerformed(): void {
		$writes = 0;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$writes): ObjectEntity {
				$writes++;

				return $this->entity('u-' . $writes, []);
			}
		);

		$records = [];
		for ($i = 0; $i < 50; $i++) {
			$records[] = ['n' => $i];
		}

		try {
			$this->node->execute(new FlowNodeCall(items: $this->items($records), config: $this->config(['maxWrites' => 10]), context: $this->registerContext));
			$this->fail('The step should not have completed: it was asked for fifty writes under a cap of ten.');
		} catch (RuntimeException $e) {
			$this->assertMatchesRegularExpression('/\b10\b/', $e->getMessage(), 'the error names the cap');
			$this->assertSame(10, $writes, 'exactly the cap was written; the rest were not');
		}

	}//end testExceedingTheCapFailsNamingTheCapAndTheWritesPerformed()

	public function testTheCapIsNeverSilentlyTruncatedIntoASuccessfulItemList(): void {
		$this->objects->method('saveObject')->willReturn($this->entity('u', []));

		$records = [];
		for ($i = 0; $i < 12; $i++) {
			$records[] = ['n' => $i];
		}

		$result = null;
		try {
			$result = $this->node->execute(new FlowNodeCall(items: $this->items($records), config: $this->config(['maxWrites' => 5]), context: $this->registerContext));
		} catch (RuntimeException $e) {
			$this->addToAssertionCount(1);
		}

		$this->assertNull($result, 'no item list is returned at all — a truncated list would read as success');

	}//end testTheCapIsNeverSilentlyTruncatedIntoASuccessfulItemList()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-deletes-count-against-the-cap
	 */
	public function testDeletesCountAgainstTheCapToo(): void {
		$this->tableOf([['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]]);

		$deletes = 0;
		$this->objects->method('deleteObject')->willReturnCallback(
			static function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$deletes): bool {
				$deletes++;

				return true;
			}
		);

		$records = array_fill(0, 20, ['retiredId' => 'r1']);

		$this->expectException(RuntimeException::class);
		try {
			$this->node->execute(new FlowNodeCall(items: $this->items($records), config: $this->deleteConfig(['maxWrites' => 5]), context: $this->registerContext));
		} finally {
			$this->assertSame(5, $deletes, 'the sixth delete is refused');
		}

	}//end testDeletesCountAgainstTheCapToo()

	/**
	 * A delete the service reports as failed still counts towards the cap.
	 *
	 * `deleteObject()` can cascade into child deletes before it fails and
	 * returns false, so a failed attempt may already have written. The cap
	 * bounds attempts, not confirmed deletes, or a batch of failing deletes
	 * would run past `maxWrites` without limit.
	 *
	 * @return void
	 */
	public function testFailedDeletesStillCountAgainstTheCap(): void {
		$this->tableOf(table: [['uuid' => 'u-1', 'data' => ['sourceId' => 'r1']]]);

		$attempts = 0;
		$this->objects->method('deleteObject')->willReturnCallback(
			static function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use (&$attempts): bool {
				$attempts++;

				return false;
			}
		);

		$records = array_fill(start_index: 0, count: 20, value: ['retiredId' => 'r1']);

		$this->expectException(RuntimeException::class);
		try {
			$this->node->execute(new FlowNodeCall(
				items: $this->items(records: $records),
				config: $this->deleteConfig(overrides: ['maxWrites' => 5]),
				context: $this->registerContext
			));
		} finally {
			$this->assertSame(5, $attempts, 'the sixth attempt is refused, failed or not');
		}

	}//end testFailedDeletesStillCountAgainstTheCap()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-default-applies-when-no-cap-is-configured
	 */
	public function testTheInstanceDefaultAppliesWhenNoCapIsConfigured(): void {
		$seenDefault = null;

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('getValueInt')
			->willReturnCallback(
				function (string $app, string $key, int $default = 0) use (&$seenDefault): int {
					$seenDefault = $default;

					return $default;
				}
			);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($this->register);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($this->schema);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->objects->method('saveObject')->willReturn($this->entity('u', []));

		$node = new ObjectWriteNode(
			new ObjectWriteStores($this->objects, $registers, $schemas),
			new ObjectWritePlatform($this->userManager, $appConfig),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);

		$node->execute(new FlowNodeCall(items: $this->items([['n' => 1]]), config: $this->config(), context: $this->registerContext));

		$this->assertSame(1000, $seenDefault, 'the shipped default cap is 1000 writes per step execution');

	}//end testTheInstanceDefaultAppliesWhenNoCapIsConfigured()

	/**
	 * With `output` set, the item's record SURVIVES and the write lands beside it.
	 *
	 * Replacing the record is fine for a write that ends a branch and wrong for
	 * one in the middle of a chain — a per-issue lock is exactly the second
	 * shape, because the run still needs the repo and the issue to do the work
	 * the lock protects. Measured while building hydra's sequencer: after the
	 * lock write, `{{repo}}` rendered empty and the next call went to
	 * `/repos//issues`.
	 *
	 * @return void
	 */
	public function testAnOutputKeyPreservesTheIncomingRecord(): void {
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				return $this->entity('uuid-1', $object);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['repo' => 'ConductionNL/hydra', 'issue' => 410]]),
			config: $this->config(['output' => 'lock', 'fields' => ['title' => '{{repo}}']]),
			context: $this->registerContext
		));

		// What the run was carrying is still there.
		$this->assertSame('ConductionNL/hydra', $out[0]['json']['repo']);
		$this->assertSame(410, $out[0]['json']['issue']);

		// And the written object is beside it, under the named key.
		$this->assertSame('uuid-1', $out[0]['json']['lock']['uuid']);
		$this->assertSame('ConductionNL/hydra', $out[0]['json']['lock']['title']);
	}

	/**
	 * WITHOUT `output`, the written object still replaces the record.
	 *
	 * The historical behaviour stays the default: changing it silently would
	 * rewrite what every existing flow sees downstream of a write.
	 *
	 * @return void
	 */
	public function testWithoutAnOutputKeyTheWrittenObjectStillReplacesTheRecord(): void {
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				return $this->entity('uuid-1', $object);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['repo' => 'ConductionNL/hydra']]),
			config: $this->config(['fields' => ['title' => 'literal']]),
			context: $this->registerContext
		));

		$this->assertArrayNotHasKey('repo', $out[0]['json']);
		$this->assertSame('uuid-1', $out[0]['json']['uuid']);
	}

	// ── Bulk mode (or-flow-bulk-object-write) ───────────────────────────

	/**
	 * The config vocabulary is pinned, `bulk` included.
	 *
	 * @return void
	 */
	public function testTheConfigVocabularyIsPinnedWithBulk(): void {
		$this->assertSame(
			[
				'register',
				'schema',
				'operation',
				'fields',
				// `payloadFrom` writes the object at a path WHOLE, for the case where
				// the properties are not known up front — a synchronization with no
				// mapping. It is an alternative to `fields`, never a companion.
				'payloadFrom',
				'match',
				'replace',
				'bulk',
				'skipWhen',
				'output',
				'confirmDelete',
				'permanent',
				'maxWrites',
				'onConflict',
				'onMissing',
				'onNoMatch',
				// The author's own word for what this object is to this flow, so a
				// later step can attach its task to it by that name. Empty records
				// nothing: the subject set is declared, never derived.
				'subjectRole',
				// The sync options: what a save keeps from the stored object, whether an
				// unchanged object is written, how a lifecycle state is written, and
				// whether every item carries its outcome.
				'keep',
				'compare',
				'lifecycle',
				'itemOutcomes',
				// Transient transition inputs the lifecycle actions read; never stored.
				'inputs',
				// Who owns the written object; the run identity still writes it.
				'owner',
			],
			$this->node->configKeys()
		);
	}

	/**
	 * Every form field edits a key the node actually reads, and the
	 * register / schema fields are pickers fed by a declared URL — never
	 * bare uuid boxes.
	 *
	 * @return void
	 */
	public function testTheConfigFormDescribesOnlyKeysTheNodeReads(): void {
		$form = $this->node->configForm();
		$keys = $this->node->configKeys();

		$this->assertNotSame([], $form);
		$byKey = [];
		foreach ($form as $field) {
			$this->assertContains($field['key'], $keys);
			$byKey[$field['key']] = $field;
		}

		foreach (['register', 'schema'] as $picker) {
			$this->assertSame('select', $byKey[$picker]['type']);
			$this->assertNotSame('', (string)($byKey[$picker]['optionsFrom'] ?? ''));
		}
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedBulkConfigurations(): array {
		$upsert = [
			'operation' => ObjectWriteNode::OP_UPSERT,
			'match' => ['@self.uuid' => '{{uuid}}'],
			'replace' => true,
			'bulk' => true,
		];

		return [
			'bulk update keeps its per-item guards' => [
				['operation' => ObjectWriteNode::OP_UPDATE, 'match' => ['title' => 'x'], 'bulk' => true],
				'supports create and upsert only',
			],
			'bulk delete keeps its per-item guards' => [
				[
					'operation' => ObjectWriteNode::OP_DELETE,
					'match' => ['@self.uuid' => '{{uuid}}'],
					'confirmDelete' => true,
					'fields' => null,
					'bulk' => true,
				],
				'supports create and upsert only',
			],
			'bulk upsert cannot patch' => [
				array_merge($upsert, ['replace' => null]),
				'cannot patch',
			],
			'bulk upsert matches on uuid alone' => [
				array_merge($upsert, ['match' => ['title' => '{{title}}']]),
				'exactly one property',
			],
			'bulk upsert refuses a composite match' => [
				array_merge($upsert, ['match' => ['@self.uuid' => '{{uuid}}', 'title' => 'x']]),
				'exactly one property',
			],
			'bulk cannot arbitrate per-row claims' => [
				['operation' => ObjectWriteNode::OP_CREATE, 'onConflict' => 'fail', 'bulk' => true],
				'cannot arbitrate',
			],
			'bulk must be a boolean' => [
				['operation' => ObjectWriteNode::OP_CREATE, 'bulk' => 'true'],
				'true or false, as a boolean',
			],
		];
	}

	/**
	 * Bulk is refused at save time wherever the bulk path's semantics are
	 * narrower than the per-item path's.
	 *
	 *
	 * @param array<string, mixed> $overrides Config overrides.
	 * @param string $because Expected message fragment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-write-bulk/spec.md#scenario-a-bulk-update-is-refused-when-the-flow-is-saved
	 * @spec openspec/specs/flow-object-write-bulk/spec.md#scenario-a-bulk-upsert-without-replace-is-refused
	 */
	#[DataProvider('refusedBulkConfigurations')]
	public function testBulkIsRefusedWhereItsSemanticsAreNarrower(array $overrides, string $because): void {
		$config = $this->config($overrides);
		foreach ($config as $key => $value) {
			if ($value === null) {
				unset($config[$key]);
			}
		}

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessageMatches('/' . preg_quote($because, '/') . '/');
		$this->node->validateConfig($config);
	}

	/**
	 * Build a well-formed empty bulk result the mock can build on.
	 *
	 * @param array<string, mixed> $overrides Bucket overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function bulkResult(array $overrides = []): array {
		return array_merge(
			[
				'saved' => [],
				'updated' => [],
				'unchanged' => [],
				'invalid' => [],
				'errors' => [],
				'statistics' => [],
			],
			$overrides
		);
	}

	/**
	 * A bulk create is ONE `saveObjects()` call carrying one row per item,
	 * each under its own generated uuid — and each output item names its row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-write-bulk/spec.md#scenario-output-items-name-their-rows-after-a-bulk-create
	 */
	public function testABulkCreateIsOneCallWithOneOwnedRowPerItem(): void {
		$sent = null;
		$this->objects->expects($this->never())->method('saveObject');
		$this->objects->expects($this->once())->method('saveObjects')->willReturnCallback(
			function (array $objects) use (&$sent): array {
				$sent = $objects;

				return $this->bulkResult();
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'a'], ['title' => 'b'], ['title' => 'c']]),
			config: $this->config(['bulk' => true, 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));

		$this->assertCount(3, $sent);
		$ids = array_column($sent, 'id');
		$this->assertCount(3, array_unique($ids));
		foreach ($ids as $id) {
			$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
		}

		$this->assertCount(3, $out);
		foreach ($out as $index => $item) {
			$this->assertSame($ids[$index], $item['json']['uuid']);
			$this->assertSame('example-hydra-cache', $item['json']['register']);
		}
	}

	/**
	 * A bulk upsert's row ids come from each item's uuid match value, so the
	 * bulk save updates exactly the rows the page named.
	 *
	 * @return void
	 */
	public function testABulkUpsertTakesRowIdsFromTheMatchValue(): void {
		$sent = null;
		$this->objects->expects($this->once())->method('saveObjects')->willReturnCallback(
			function (array $objects) use (&$sent): array {
				$sent = $objects;

				return $this->bulkResult();
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: $this->items([['uuid' => 'row-1', 'title' => 'a'], ['uuid' => 'row-2', 'title' => 'b']]),
			config: $this->config([
				'operation' => ObjectWriteNode::OP_UPSERT,
				'match' => ['@self.uuid' => '{{uuid}}'],
				'replace' => true,
				'bulk' => true,
				'fields' => ['title' => '{{title}}'],
			]),
			context: $this->registerContext
		));

		$this->assertSame(['row-1', 'row-2'], array_column($sent, 'id'));
	}

	/**
	 * An upsert item whose match value does not resolve fails rather than
	 * widening into a create — a match key is never omitted.
	 *
	 * @return void
	 */
	public function testABulkUpsertWithAnUnresolvedMatchValueFailsTheItem(): void {
		$this->objects->expects($this->never())->method('saveObjects');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/never omitted/');
		$this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'no-uuid-here']]),
			config: $this->config([
				'operation' => ObjectWriteNode::OP_UPSERT,
				'match' => ['@self.uuid' => '{{uuid}}'],
				'replace' => true,
				'bulk' => true,
				'fields' => ['title' => '{{title}}'],
			]),
			context: $this->registerContext
		));
	}

	/**
	 * A page larger than the cap is refused BEFORE the call — one bulk call
	 * has no honest midpoint to stop at.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-write-bulk/spec.md#requirement-a-bulk-result-with-rejected-rows-fails-the-step-loudly
	 * @spec openspec/specs/flow-object-write-bulk/spec.md#scenario-a-page-over-the-cap-writes-nothing
	 */
	public function testABulkPageOverTheCapWritesNothing(): void {
		$this->objects->expects($this->never())->method('saveObjects');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/nothing was written/');
		$this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'a'], ['title' => 'b'], ['title' => 'c']]),
			config: $this->config(['bulk' => true, 'maxWrites' => 2, 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));
	}

	/**
	 * A bulk result carrying rejected rows fails the step loudly — refusals
	 * land in the result's buckets, and folding them into per-item output
	 * would be a hollow success.
	 *
	 * @return void
	 */
	public function testABulkResultWithRejectedRowsFailsLoudly(): void {
		$this->objects->method('saveObjects')->willReturn(
			$this->bulkResult([
				'invalid' => [['object' => [], 'error' => 'Row 2 failed schema validation']],
				'errors' => [['error' => 'Row 2 failed schema validation', 'type' => 'ValidationException']],
			])
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/rejected 1 of its rows.*Row 2 failed schema validation.*not rolled back/');
		$this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'a']]),
			config: $this->config(['bulk' => true, 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));
	}

	/**
	 * When the bulk result carries the serialised row, the output item
	 * prefers it over the sent payload — server-computed fields included.
	 *
	 * @return void
	 */
	public function testBulkOutputPrefersTheServersSerialisedRow(): void {
		$this->objects->method('saveObjects')->willReturnCallback(
			function (array $objects): array {
				$row = $objects[0];

				return $this->bulkResult([
					'saved' => [
						[
							'@self' => ['uuid' => $row['id']],
							'title' => $row['title'],
							'serverComputed' => 'slug-a',
						],
					],
				]);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'a']]),
			config: $this->config(['bulk' => true, 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));

		$this->assertSame('slug-a', $out[0]['json']['serverComputed']);
		$this->assertArrayNotHasKey('@self', $out[0]['json']);
	}

	// ── skipWhen (or-flow-object-write-skip-when) ───────────────────────

	/**
	 * An item the flow marked `skip` passes through and is never written.
	 *
	 * @spec openspec/specs/flow-object-write-skip-when/spec.md#scenario-an-unchanged-item-is-not-rewritten
	 *
	 * @return void
	 */
	public function testASkippedItemIsEmittedButNotWritten(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'a', 'contract' => ['outcome' => 'skip']]]),
			config: $this->config(['skipWhen' => 'contract.outcome']),
			context: $this->registerContext
		));

		$this->assertCount(1, $out, 'a skipped item must still be emitted, never dropped');
		$this->assertSame('a', $out[0]['json']['title']);
		$this->assertSame('skip', $out[0]['json']['contract']['outcome']);
	}

	/**
	 * Mixed pages keep every item, in order, and write only the unskipped.
	 *
	 * @return void
	 */
	public function testOnlyUnskippedItemsAreWrittenAndOrderIsKept(): void {
		$written = [];
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$written): ObjectEntity {
				$written[] = $object['title'] ?? null;

				return $this->entity('u', $object);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([
				['title' => 'keep-1', 'contract' => ['outcome' => 'create']],
				['title' => 'skip-me', 'contract' => ['outcome' => 'skip']],
				['title' => 'keep-2', 'contract' => ['outcome' => 'update']],
			]),
			config: $this->config(['skipWhen' => 'contract.outcome', 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));

		$this->assertCount(3, $out, 'every input item must be emitted');
		$this->assertSame(['keep-1', 'keep-2'], $written, 'only unskipped items are written');
		$this->assertSame('skip-me', $out[1]['json']['title'], 'the skipped item keeps its place');
	}

	/**
	 * A skipped item costs no write, so it cannot exhaust the cap.
	 *
	 * @return void
	 */
	public function testSkippedItemsDoNotConsumeTheWriteCap(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([
				['title' => 'a', 'contract' => ['outcome' => 'skip']],
				['title' => 'b', 'contract' => ['outcome' => 'skip']],
				['title' => 'c', 'contract' => ['outcome' => 'skip']],
			]),
			config: $this->config(['skipWhen' => 'contract.outcome', 'maxWrites' => 1]),
			context: $this->registerContext
		));

		$this->assertCount(3, $out);
	}

	/**
	 * Only `true` and the word `skip` skip. "false" and "0" are truthy in PHP
	 * and must NOT silence a write.
	 *
	 * @return void
	 */
	public function testOnlyADeliberateSkipValueSkips(): void {
		$this->objects->expects($this->exactly(2))->method('saveObject')->willReturn($this->entity('u', []));

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([
				['title' => 'a', 'flag' => 'false'],
				['title' => 'b', 'flag' => '0'],
				['title' => 'c', 'flag' => true],
			]),
			config: $this->config(['skipWhen' => 'flag', 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));

		$this->assertCount(3, $out);
	}

	/**
	 * With `skipWhen` absent, nothing changes — the guard is opt-in.
	 *
	 * @return void
	 */
	public function testWithoutSkipWhenEveryItemIsStillWritten(): void {
		$this->objects->expects($this->exactly(2))->method('saveObject')->willReturn($this->entity('u', []));

		$this->node->execute(new FlowNodeCall(
			items: $this->items([
				['title' => 'a', 'contract' => ['outcome' => 'skip']],
				['title' => 'b', 'contract' => ['outcome' => 'skip']],
			]),
			config: $this->config(['fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));
	}

	/**
	 * In BULK, a skipped row is not sent, and an all-skipped page never calls
	 * saveObjects() at all.
	 *
	 * @return void
	 */
	public function testBulkExcludesSkippedRowsAndSkipsTheCallEntirely(): void {
		$sent = null;
		$this->objects->method('saveObjects')->willReturnCallback(
			function (array $objects) use (&$sent): array {
				$sent = $objects;

				return ['saved' => [], 'updated' => [], 'unchanged' => [], 'invalid' => [], 'errors' => [], 'statistics' => []];
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: $this->items([
				['title' => 'a', 'contract' => ['outcome' => 'skip']],
				['title' => 'b', 'contract' => ['outcome' => 'create']],
			]),
			config: $this->config(['bulk' => true, 'skipWhen' => 'contract.outcome', 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));

		$this->assertCount(1, $sent, 'only the unskipped row is sent');
		$this->assertCount(2, $out, 'both items are emitted');

		// An all-skipped page must not reach the service at all.
		$this->objects->expects($this->never())->method('saveObjects');
		$allSkipped = $this->node->execute(new FlowNodeCall(
			items: $this->items([['title' => 'x', 'contract' => ['outcome' => 'skip']]]),
			config: $this->config(['bulk' => true, 'skipWhen' => 'contract.outcome', 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext
		));
		$this->assertCount(1, $allSkipped);
	}

	/**
	 * The positive case of the PR's headline bug fix: a successful bulk write
	 * reports the server's actual saved/updated/unchanged counts, not just
	 * "no report on failure" (review feedback — the only prior bulk-report
	 * test covered the failure path, so the counts themselves were unpinned).
	 *
	 * The three buckets have distinct sizes (3 / 2 / 1) so that reading any
	 * one bucket from another's key fails the assertion.
	 *
	 * @return void
	 */
	public function testABulkWriteReportsItsSavedUpdatedAndUnchangedCounts(): void {
		$this->objects->method('saveObjects')->willReturn(
			$this->bulkResult(
				[
					'saved' => [
						['@self' => ['uuid' => 'a'], 'title' => 'a'],
						['@self' => ['uuid' => 'b'], 'title' => 'b'],
						['@self' => ['uuid' => 'c'], 'title' => 'c'],
					],
					'updated' => [
						['@self' => ['uuid' => 'd'], 'title' => 'd'],
						['@self' => ['uuid' => 'e'], 'title' => 'e'],
					],
					'unchanged' => [
						['@self' => ['uuid' => 'f'], 'title' => 'f'],
					],
				]
			)
		);

		$report = new FlowStepReport();

		$this->node->execute(new FlowNodeCall(
			items: $this->items(
				[
					['title' => 'a'],
					['title' => 'b'],
					['title' => 'c'],
					['title' => 'd'],
					['title' => 'e'],
					['title' => 'f'],
				]
			),
			config: $this->config(['bulk' => true, 'fields' => ['title' => '{{title}}']]),
			context: $this->registerContext + [FlowStepReport::CONTEXT_KEY => $report]
		));

		$this->assertSame(
			[
				'write' => [
					'created' => ['count' => 3],
					'updated' => ['count' => 2],
					'unchanged' => ['count' => 1],
				],
			],
			$report->take()
		);
	}//end testABulkWriteReportsItsSavedUpdatedAndUnchangedCounts()

	/**
	 * Regression coverage for the writeReport() ordering contract (review
	 * feedback on #4772): if output processing throws after the bulk write
	 * already succeeded, no report is written — a report describes a
	 * COMPLETED node execution, not "objects were persisted".
	 *
	 * Reaches the real failure through the public `execute()` surface rather
	 * than mocking a step of the node under test, specifically to avoid
	 * widening any method's visibility for testability alone: `outputJson()`
	 * casts `config.output` with `(string)`, and PHP's own string-conversion
	 * rule turns a non-stringable OBJECT there into a real, uncatchable-by-
	 * the-node `\Error` — a genuine failure inside the real output-processing
	 * code, not a stand-in for one.
	 *
	 * @return void
	 */
	public function testNoReportIsWrittenWhenBulkOutputProcessingFails(): void {
		$this->objects->method('saveObjects')->willReturn($this->bulkResult());

		$report = new FlowStepReport();

		$this->expectException(\Error::class);
		$this->expectExceptionMessage('could not be converted to string');

		try {
			$this->node->execute(new FlowNodeCall(
				items: $this->items([['title' => 'a']]),
				config: // `output` is normally a string key name; an object here has
				// no business meaning — it exists purely to make outputJson()'s
				// `(string)` cast fail with a real PHP `\Error`.
				$this->config(['bulk' => true, 'fields' => ['title' => '{{title}}'], 'output' => new \stdClass()]),
				context: $this->registerContext + [FlowStepReport::CONTEXT_KEY => $report]
			));
		} finally {
			$this->assertSame([], $report->take(), 'no report is written for a step that did not finish');
		}
	}//end testNoReportIsWrittenWhenBulkOutputProcessingFails()

	/**
	 * A dry-run asks the step what it would write and writes nothing.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-can-say-what-it-would-do
	 *
	 * @return void
	 */
	public function testPreviewNamesTheFieldsItWouldSetAndWritesNothing(): void {
		$this->objects->expects($this->never())->method('saveObject');

		$preview = $this->node->preview(new FlowNodeCall(
			items: [FlowItems::item(json: ['id' => 'o1'])],
			config: ['register' => 'dossiq', 'schema' => 'case', 'operation' => 'update', 'fields' => ['status' => 'closed', 'closedBy' => '{{ user }}']],
			context: []
		));

		self::assertSame(
			[
				'summary' => 'update an object in dossiq / case',
				'changes' => [['field' => 'status', 'value' => 'closed'], ['field' => 'closedBy', 'value' => '{{ user }}']],
			],
			$preview
		);
	}//end testPreviewNamesTheFieldsItWouldSetAndWritesNothing()

	/**
	 * A misspelt conflict policy must not fall back to overwriting a claim.
	 *
	 * @return void
	 */
	public function testAnUnknownConflictPolicyIsRefusedAtSaveTime(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('"onConflict" must be one of: overwrite, fail.');

		$this->node->validateConfig(
			['register' => 'reg', 'schema' => 'sch', 'operation' => 'create', 'fields' => ['a' => 1], 'onConflict' => 'fial']
		);

	}//end testAnUnknownConflictPolicyIsRefusedAtSaveTime()
}//end class
