<?php

/**
 * Tests for the sync options of the object-write step: keep, compare, outcomes, lifecycle import and simulation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunMarkingStore;
use OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowReadOnly;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteChecks;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteLifecycleServices;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\Flow\PreviewStepDispatcher;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStatesKeeper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\ObjectWriteValidation;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use Opis\JsonSchema\ValidationResult;
use OCA\OpenRegister\Tests\Unit\Service\Flow\DryRunCountingNode;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use UnexpectedValueException;

require_once __DIR__ . '/../PreviewStepDispatcherTest.php';

/**
 * A source read that hands the flow the items it was built with.
 */
class SyncSourceReadNode extends DryRunCountingNode implements IFlowReadOnly {
	public array $records = [];

	public function execute(FlowNodeCall $call): array {
		$this->runs++;
		return $this->records;
	}
}

/**
 * An upsert keyed on a source id against a small in-memory table.
 */
class ObjectWriteNodeSyncTest extends TestCase {
	private ObjectService&MockObject $objects;
	private Schema $schema;

	/**
	 * Stored rows: uuid to data.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $table = [];

	/**
	 * What was written: [kind, uuid, data].
	 *
	 * @var list<array{0: string, 1: string, 2: array}>
	 */
	private array $writes = [];

	private ?LifecycleStatesKeeperInterface $keeper = null;
	private ?LifecycleOffEdgeMoveInterface $move = null;
	private ?ValidateObjectInterface $validator = null;
	private ?\OCA\OpenRegister\Service\Lifecycle\LifecycleTransientInputs $inputs = null;

	/**
	 * The inputs held for the object while it was patched, per patch.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $heldWhilePatching = [];

	protected function setUp(): void {
		parent::setUp();

		$this->schema = new Schema();
		$this->schema->setId(2);
		$this->schema->setSlug('case');

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$this->objects->method('findAll')->willReturnCallback(function (array $config = []): array {
			$sourceId = ($config['filters']['sourceId'] ?? null);
			$hits = [];
			foreach ($this->table as $uuid => $data) {
				if (($data['sourceId'] ?? null) === $sourceId) {
					$hits[] = $this->entity(uuid: $uuid, data: $data);
				}
			}

			return $hits;
		});
		$this->objects->method('patchObject')->willReturnCallback(function (ObjectPatch $patch): ObjectEntity {
			$this->writes[] = ['patch', $patch->objectId, $patch->data];
			$this->heldWhilePatching[] = ($this->inputs?->inputsFor(uuid: $patch->objectId) ?? []);
			return $this->entity(uuid: $patch->objectId, data: array_replace($this->table[$patch->objectId] ?? [], $patch->data));
		});
		$this->objects->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options): ObjectEntity {
			$uuid = (string)($options->uuid ?? 'new');
			$this->writes[] = ['save', $uuid, $object];
			return $this->entity(uuid: $uuid, data: $object);
		});
	}//end setUp()

	private function node(): ObjectWriteNode {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('cases');

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($this->schema);
		$schemas->method('find')->willReturn($this->schema);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('isEnabled')->willReturn(true);
			return $user;
		});
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default = 0): int => $default);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return new ObjectWriteNode(
			new ObjectWriteStores($this->objects, $registers, $schemas),
			new ObjectWritePlatform(
				$users,
				$appConfig,
				new ObjectWriteLifecycleServices($this->keeper, $this->move, $this->inputs),
				new ObjectWriteChecks(validator: $this->writeValidation()),
			),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end node()

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	private function config(array $overrides = []): array {
		return array_merge(
			[
				'register' => 'cases',
				'schema' => 'case',
				'operation' => 'upsert',
				'match' => [['property' => 'sourceId', 'value' => '{{key}}']],
				'fields' => ['sourceId' => '{{key}}', 'title' => '{{title}}', 'identifier' => '{{key}}', 'tags' => '{{tags}}'],
			],
			$overrides
		);
	}//end config()

	/**
	 * Three source records: one new, one changed, one as stored.
	 *
	 * @return array The items.
	 */
	private function items(): array {
		$this->table = [
			'u-changed' => ['sourceId' => 'AQ-2', 'title' => 'Old title', 'identifier' => 'ZAAK-2', 'tags' => ['klant']],
			'u-same' => ['sourceId' => 'AQ-3', 'title' => 'Same', 'identifier' => 'ZAAK-3', 'tags' => ['b', 'a']],
		];

		return [
			FlowItems::item(json: ['key' => 'AQ-1', 'title' => 'New', 'tags' => ['x']]),
			FlowItems::item(json: ['key' => 'AQ-2', 'title' => 'New title', 'tags' => ['klant']]),
			FlowItems::item(json: ['key' => 'AQ-3', 'title' => 'Same', 'tags' => ['a', 'b']]),
		];
	}//end items()

	private function executeStep(array $config, array $items): array {
		$report = new FlowStepReport();
		$out = $this->node()->execute(new FlowNodeCall(items: $items, config: $config, context: ['runAs' => 'alice', FlowStepReport::CONTEXT_KEY => $report]));

		return [$out, $report->take()];
	}//end run()

	public function testSemanticCompareLeavesAnUnchangedObjectUnwrittenAndKeepHoldsTheFrozenIdentifier(): void {
		[$out, $report] = $this->executeStep(
			config: $this->config(['keep' => ['fields' => ['identifier']], 'compare' => 'semantic', 'itemOutcomes' => true]),
			items: $this->items()
		);

		self::assertSame(['save', 'patch'], array_column($this->writes, 0));
		self::assertSame('ZAAK-2', $this->writes[1][2]['identifier']);
		self::assertSame(['created', 'updated', 'unchanged'], array_map(static fn (array $item): string => $item['json']['_write']['outcome'], $out));
		self::assertSame('u-same', $out[2]['json']['_write']['uuid']);
		self::assertTrue($out[1]['json']['_write']['kept']);
		self::assertSame(['created' => 1, 'updated' => 1, 'unchanged' => 1, 'kept' => 2, 'deleted' => 0, 'skipped' => 0, 'failed' => 0], $report['outcomes']);
		self::assertSame(1, $report['write']['updated']['count']);
	}//end testSemanticCompareLeavesAnUnchangedObjectUnwrittenAndKeepHoldsTheFrozenIdentifier()

	/**
	 * A replace write keeps a readOnly generated identifier keep names: written back as stored, never "changed".
	 *
	 * @return void
	 */
	public function testAReplaceWriteKeepsANamedReadOnlyIdentifierUnchanged(): void {
		$this->schema->setProperties(['sourceId' => ['type' => 'string'], 'title' => ['type' => 'string'], 'identifier' => ['type' => 'string', 'readOnly' => true], 'tags' => ['type' => 'array']]);

		[$out] = $this->executeStep(
			config: $this->config(['replace' => true, 'keep' => ['fields' => ['identifier']], 'compare' => 'semantic', 'itemOutcomes' => true]),
			items: $this->items()
		);

		$updated = array_values(array_filter($this->writes, static fn (array $write): bool => $write[1] === 'u-changed'));
		self::assertCount(1, $updated);
		self::assertSame('ZAAK-2', $updated[0][2]['identifier']);
		self::assertSame(['created', 'updated', 'unchanged'], array_map(static fn (array $item): string => $item['json']['_write']['outcome'], $out));
		self::assertSame(['title'], $out[1]['json']['_write']['changed']);
	}//end testAReplaceWriteKeepsANamedReadOnlyIdentifierUnchanged()

	public function testWithoutCompareEveryMatchIsWrittenAndNoItemCarriesAnOutcome(): void {
		[$out, $report] = $this->executeStep(config: $this->config(), items: $this->items());

		self::assertSame(['save', 'patch', 'patch'], array_column($this->writes, 0));
		self::assertArrayNotHasKey('_write', $out[0]['json']);
		self::assertSame(2, $report['outcomes']['updated']);
	}//end testWithoutCompareEveryMatchIsWrittenAndNoItemCarriesAnOutcome()

	public function testAFailedItemCarriesItsOutcomeUnderContinue(): void {
		$this->table = [];
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$this->objects->method('findAll')->willReturn([]);
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('refused'));

		$report = new FlowStepReport();
		$out = $this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-9', 'title' => 't', 'tags' => []])],
			config: $this->config(['itemOutcomes' => true]),
			context: ['runAs' => 'alice', 'stepOnError' => 'continue', FlowStepReport::CONTEXT_KEY => $report]
		));

		self::assertSame(['outcome' => 'failed', 'uuid' => null, 'error' => 'refused'], $out[0]['json']['_write']);
		self::assertSame(1, $report->take()['outcomes']['failed']);
	}//end testAFailedItemCarriesItsOutcomeUnderContinue()

	public function testTheReportKeepsTheReasonOfEveryFailedWrite(): void {
		$this->table = [];
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$this->objects->method('findAll')->willReturn([]);
		$long = str_repeat('x', 600);
		$this->objects->method('saveObject')->willReturnCallback(function (array $object) use ($long): ObjectEntity {
			return match ($object['sourceId'] ?? '') {
				'AQ-2' => throw new RuntimeException('refused: no result'),
				'AQ-3' => throw new RuntimeException($long),
				default => $this->entity(uuid: 'u-new', data: $object),
			};
		});

		$report = new FlowStepReport();
		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'title' => 't', 'tags' => []]), FlowItems::item(json: ['key' => 'AQ-2', 'title' => 't', 'tags' => []]), FlowItems::item(json: ['key' => 'AQ-3', 'title' => 't', 'tags' => []])],
			config: $this->config(),
			context: ['runAs' => 'alice', 'stepOnError' => 'continue', FlowStepReport::CONTEXT_KEY => $report]
		));
		$taken = $report->take();

		self::assertSame(2, $taken['outcomes']['failed']);
		self::assertSame([1, 2], array_column($taken['failures'], 'item'));
		self::assertSame('refused: no result', $taken['failures'][0]['error']);
		self::assertSame(str_repeat('x', 500).'…', $taken['failures'][1]['error']);
	}//end testTheReportKeepsTheReasonOfEveryFailedWrite()

	public function testAStepWithoutFailuresCarriesNoFailuresKey(): void {
		$report = new FlowStepReport();
		$this->node()->execute(new FlowNodeCall(items: $this->items(), config: $this->config(), context: ['runAs' => 'alice', FlowStepReport::CONTEXT_KEY => $report]));

		self::assertArrayNotHasKey('failures', $report->take());
	}//end testAStepWithoutFailuresCarriesNoFailuresKey()

	public function testSimulateDecidesEveryOutcomeAndWritesNothing(): void {
		$out = $this->node()->simulate(new FlowNodeCall(
			items: $this->items(),
			config: $this->config(['compare' => 'semantic', 'keep' => ['fields' => ['identifier']]]),
			context: ['runAs' => 'alice']
		));

		self::assertSame([], $this->writes);
		self::assertSame(['created', 'updated', 'unchanged'], array_map(static fn (array $item): string => $item['json']['_write']['outcome'], $out));
		self::assertSame('u-changed', $out[1]['json']['_write']['uuid']);
	}//end testSimulateDecidesEveryOutcomeAndWritesNothing()

	/**
	 * The write-validation port over the test's validator, or null without one.
	 *
	 * @return ObjectWriteValidation|null
	 */
	private function writeValidation(): ?ObjectWriteValidation {
		if ($this->validator === null) {
			return null;
		}

		return new ObjectWriteValidation($this->validator);
	}//end writeValidation()

	/**
	 * A validator that refuses any object without a `title`, recording what it was given.
	 *
	 * @param array<int, array<string, mixed>> $seen Receives each validated object.
	 *
	 * @return ValidateObjectInterface
	 */
	private function titleRequiringValidator(array &$seen): ValidateObjectInterface {
		$validator = $this->createMock(ValidateObjectInterface::class);
		$validator->method('validateObject')->willReturnCallback(function (array $object) use (&$seen): ValidationResult {
			$seen[] = $object;
			$result = $this->createMock(ValidationResult::class);
			$result->method('isValid')->willReturn(($object['title'] ?? '') !== '');
			return $result;
		});
		$validator->method('generateErrorMessage')->willReturn('title is required');

		return $validator;
	}//end titleRequiringValidator()

	public function testSimulateReportsAWriteTheSchemaWouldRefuseAsFailedWithItsReason(): void {
		$seen = [];
		$this->validator = $this->titleRequiringValidator($seen);
		$this->schema->setHardValidation(true);
		$items = $this->items();
		$items[0] = FlowItems::item(json: ['key' => 'AQ-1', 'title' => '', 'tags' => ['x']]);

		$out = $this->node()->simulate(new FlowNodeCall(items: $items, config: $this->config(['compare' => 'semantic', 'keep' => ['fields' => ['identifier']]]), context: ['runAs' => 'alice']));

		self::assertSame([], $this->writes);
		self::assertSame(['outcome' => 'failed', 'uuid' => null, 'error' => 'title is required'], $out[0]['json']['_write']);
		self::assertSame(['updated', 'unchanged'], [$out[1]['json']['_write']['outcome'], $out[2]['json']['_write']['outcome']]);
		self::assertCount(2, $seen, 'only the would-create and the would-update are validated');
		self::assertSame('ZAAK-2', $seen[1]['identifier'], 'an update is validated over the matched object');
	}//end testSimulateReportsAWriteTheSchemaWouldRefuseAsFailedWithItsReason()

	public function testSimulateSkipsValidationWhenTheRealSaveWouldNot(): void {
		$seen = [];
		$this->validator = $this->titleRequiringValidator($seen);
		$this->schema->setHardValidation(false);
		$items = $this->items();
		$items[0] = FlowItems::item(json: ['key' => 'AQ-1', 'title' => '', 'tags' => ['x']]);

		$out = $this->node()->simulate(new FlowNodeCall(items: $items, config: $this->config(), context: ['runAs' => 'alice']));

		self::assertSame([], $seen);
		self::assertSame('created', $out[0]['json']['_write']['outcome']);
	}//end testSimulateSkipsValidationWhenTheRealSaveWouldNot()

	public function testSimulateValidatesADraftWithItsRequiredFieldsExcusedAsTheRealSaveDoes(): void {
		$excusals = [];
		$validator = $this->createMock(ValidateObjectInterface::class);
		$validator->method('validateObject')->willReturnCallback(function (array $object, $schema = null, $schemaObject = null, array $notSupplied = []) use (&$excusals): ValidationResult {
			$excusals[] = $notSupplied;
			$result = $this->createMock(ValidationResult::class);
			$result->method('isValid')->willReturn(true);
			return $result;
		});
		$this->validator = $validator;
		$this->schema->setHardValidation(false);
		$this->schema->setRequired(['title']);
		$items = [
			FlowItems::item(json: ['key' => 'AQ-1', 'title' => '', 'status' => 'draft']),
			FlowItems::item(json: ['key' => 'AQ-2', 'title' => 'Final', 'status' => 'published']),
		];
		$config = $this->config(['fields' => ['sourceId' => '{{key}}', 'title' => '{{title}}', '@self' => ['status' => '{{status}}']]]);

		$out = $this->node()->simulate(new FlowNodeCall(items: $items, config: $config, context: ['runAs' => 'alice']));

		self::assertSame([['title' => 'draft']], $excusals, 'only the draft is validated, with required excused');
		self::assertSame(['created', 'created'], [$out[0]['json']['_write']['outcome'], $out[1]['json']['_write']['outcome']]);
	}//end testSimulateValidatesADraftWithItsRequiredFieldsExcusedAsTheRealSaveDoes()

	public function testSimulateRefusesACreateInAStateANewObjectMayNotStartIn(): void {
		$this->schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status', 'initial' => 'open', 'createStates' => ['draft']]]);
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'open']];
		$items = [
			FlowItems::item(json: ['key' => 'AQ-1', 'status' => 'closed']),
			FlowItems::item(json: ['key' => 'AQ-2', 'status' => 'closed']),
			FlowItems::item(json: ['key' => 'AQ-3', 'status' => 'draft']),
			FlowItems::item(json: ['key' => 'AQ-4']),
		];
		$config = $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}'], 'itemOutcomes' => true]);

		$out = $this->node()->simulate(new FlowNodeCall(items: $items, config: $config, context: ['runAs' => 'alice']));

		self::assertSame(['updated', 'failed', 'created', 'created'], array_map(static fn (array $item): string => $item['json']['_write']['outcome'], $out));
		self::assertSame('A new object starts in "open"; "closed" cannot be set when it is created.', $out[1]['json']['_write']['error']);
	}//end testSimulateRefusesACreateInAStateANewObjectMayNotStartIn()

	public function testSimulateLetsAnImportOrADynamicInitialStartAnywhere(): void {
		$items = [FlowItems::item(json: ['key' => 'AQ-9', 'status' => 'closed'])];
		$config = $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}']]);

		$this->schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status', 'initial' => 'open']]);
		$imported = $this->node()->simulate(new FlowNodeCall(items: $items, config: $config + ['lifecycle' => 'import'], context: ['runAs' => 'alice']));
		$this->schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status', 'initial' => '@ref.caseType.initialStatus']]);
		$dynamic = $this->node()->simulate(new FlowNodeCall(items: $items, config: $config, context: ['runAs' => 'alice']));

		self::assertSame('created', $imported[0]['json']['_write']['outcome']);
		self::assertSame('created', $dynamic[0]['json']['_write']['outcome']);
	}//end testSimulateLetsAnImportOrADynamicInitialStartAnywhere()

	public function testSimulateReportsAnItemThatWouldFail(): void {
		$out = $this->node()->simulate(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-404'])],
			config: $this->config(['operation' => 'update']),
			context: ['runAs' => 'alice']
		));

		self::assertSame('failed', $out[0]['json']['_write']['outcome']);
		self::assertNotNull($out[0]['json']['_write']['error']);
	}//end testSimulateReportsAnItemThatWouldFail()

	public function testLifecycleImportCreatesInTheImportScopeAndMovesAChangedStateOffTheEdges(): void {
		$this->schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status']]);
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'open']];

		$this->keeper = $this->createMock(LifecycleStatesKeeperInterface::class);
		$this->keeper->expects($this->exactly(2))->method('keepingStates')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$this->move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$this->move->expects($this->once())->method('moveOffTheEdgesWith')
			->with('u-1', ['toState' => 'closed', 'app' => 'openregister', 'reason' => 'Imported by flow f-1, run r-1.', 'with' => []])
			->willReturn($this->entity(uuid: 'u-1', data: []));

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'status' => 'closed']), FlowItems::item(json: ['key' => 'AQ-2', 'status' => 'closed'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}'], 'lifecycle' => 'import']),
			context: ['runAs' => 'alice', 'flowId' => 'f-1', 'runUuid' => 'r-1']
		));

		self::assertSame(['patch', 'save'], array_column($this->writes, 0));
	}//end testLifecycleImportCreatesInTheImportScopeAndMovesAChangedStateOffTheEdges()

	public function testInputsAreHeldWhileTheMatchIsUpdatedAndNeverWritten(): void {
		$this->inputs = new \OCA\OpenRegister\Service\Lifecycle\LifecycleTransientInputs();
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'open']];

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'status' => 'closed', 'result' => 'granted']), FlowItems::item(json: ['key' => 'AQ-2', 'status' => 'open'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}'], 'inputs' => ['resultType' => '{{result}}', 'unset' => '{{missing}}']]),
			context: ['runAs' => 'alice']
		));

		self::assertSame([['resultType' => 'granted']], $this->heldWhilePatching);
		self::assertSame(['patch', 'save'], array_column($this->writes, 0));
		self::assertArrayNotHasKey('resultType', $this->writes[0][2]);
		self::assertArrayNotHasKey('resultType', $this->writes[1][2]);
		self::assertSame([], $this->inputs->inputsFor(uuid: 'u-1'));
	}//end testInputsAreHeldWhileTheMatchIsUpdatedAndNeverWritten()

	public function testInputsReachTheOffEdgeMoveOfALifecycleImport(): void {
		$this->schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status']]);
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'open']];
		$this->inputs = new \OCA\OpenRegister\Service\Lifecycle\LifecycleTransientInputs();
		$this->keeper = new LifecycleStatesKeeper();
		$held = [];
		$this->move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$this->move->expects($this->once())->method('moveOffTheEdgesWith')->willReturnCallback(function (string $uuid) use (&$held): ObjectEntity {
			$held = $this->inputs->inputsFor(uuid: $uuid);
			return $this->entity(uuid: $uuid, data: []);
		});

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'status' => 'closed', 'result' => 'granted'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}'], 'lifecycle' => 'import', 'inputs' => ['resultType' => '{{result}}']]),
			context: ['runAs' => 'alice', 'flowId' => 'f-1', 'runUuid' => 'r-1']
		));

		self::assertSame(['resultType' => 'granted'], $held);
		self::assertSame([], $this->inputs->inputsFor(uuid: 'u-1'));
	}//end testInputsReachTheOffEdgeMoveOfALifecycleImport()

	public function testALifecycleImportUpdateRunsInTheImportScopeSoAnAppListenerSeesIt(): void {
		$this->schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status']]);
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'draft'], 'u-2' => ['sourceId' => 'AQ-2', 'status' => 'approved']];
		$keeper = new LifecycleStatesKeeper();
		$this->keeper = $keeper;
		$seen = [];
		$this->move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$this->move->expects($this->once())->method('moveOffTheEdgesWith')->willReturnCallback(function (string $uuid) use ($keeper, &$seen): ObjectEntity {
			// An app-style listener on the transition asks whether the write is an import.
			$seen[] = ['move', $keeper->isKeepingStates()];
			return $this->entity(uuid: $uuid, data: []);
		});
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$this->objects->method('findAll')->willReturnCallback(fn (array $config = []): array => array_values(array_map(
			fn (string $uuid): ObjectEntity => $this->entity(uuid: $uuid, data: $this->table[$uuid]),
			array_keys(array_filter($this->table, static fn (array $row): bool => $row['sourceId'] === ($config['filters']['sourceId'] ?? null)))
		)));
		$this->objects->method('patchObject')->willReturnCallback(function (ObjectPatch $patch) use ($keeper, &$seen): ObjectEntity {
			$seen[] = ['patch', $keeper->isKeepingStates()];
			return $this->entity(uuid: $patch->objectId, data: $patch->data);
		});

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'status' => 'approved', 'note' => 'x']), FlowItems::item(json: ['key' => 'AQ-2', 'status' => 'approved', 'note' => 'y'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}', 'note' => '{{note}}'], 'lifecycle' => 'import']),
			context: ['runAs' => 'alice', 'flowId' => 'f-1', 'runUuid' => 'r-1']
		));

		self::assertSame([['move', true], ['patch', true], ['patch', true]], $seen);
		self::assertFalse($keeper->isKeepingStates());
	}//end testALifecycleImportUpdateRunsInTheImportScopeSoAnAppListenerSeesIt()

	public function testAnUpdateWithoutLifecycleImportRunsOutsideTheImportScope(): void {
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'draft']];
		$keeper = new LifecycleStatesKeeper();
		$this->keeper = $keeper;
		$seen = [];
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$this->objects->method('findAll')->willReturn([$this->entity(uuid: 'u-1', data: $this->table['u-1'])]);
		$this->objects->method('patchObject')->willReturnCallback(function (ObjectPatch $patch) use ($keeper, &$seen): ObjectEntity {
			$seen[] = $keeper->isKeepingStates();
			return $this->entity(uuid: $patch->objectId, data: $patch->data);
		});

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'status' => 'approved'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}', 'status' => '{{status}}']]),
			context: ['runAs' => 'alice']
		));

		self::assertSame([false], $seen);
	}//end testAnUpdateWithoutLifecycleImportRunsOutsideTheImportScope()

	public function testInputsWithoutTheCarrierFailLoudly(): void {
		$this->table = ['u-1' => ['sourceId' => 'AQ-1', 'status' => 'open']];
		$this->expectException(RuntimeException::class);

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1', 'result' => 'granted'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}'], 'inputs' => ['resultType' => '{{result}}']]),
			context: ['runAs' => 'alice']
		));
	}//end testInputsWithoutTheCarrierFailLoudly()

	public function testLifecycleImportWithoutTheImportScopeFailsLoudly(): void {
		$this->table = [];
		$this->expectException(RuntimeException::class);

		$this->node()->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['key' => 'AQ-1'])],
			config: $this->config(['fields' => ['sourceId' => '{{key}}'], 'lifecycle' => 'import']),
			context: ['runAs' => 'alice']
		));
	}//end testLifecycleImportWithoutTheImportScopeFailsLoudly()

	/**
	 * @return array<string, array{0: array}>
	 */
	public static function refusedSyncConfigurations(): array {
		return [
			'compare out of vocabulary' => [['compare' => 'strict']],
			'lifecycle out of vocabulary' => [['lifecycle' => 'force']],
			'keep fields not a list' => [['keep' => ['fields' => 'identifier']]],
			'keep propertiesByName names not a list' => [['keep' => ['propertiesByName' => ['path' => 'properties', 'names' => 'x']]]],
			'itemOutcomes not a boolean' => [['itemOutcomes' => 'yes']],
			'inputs not an object' => [['inputs' => ['resultType']]],
			'inputs as text' => [['inputs' => 'resultType']],
			'inputs in bulk mode' => [['inputs' => ['resultType' => '{{result}}'], 'bulk' => true, 'match' => [['property' => 'uuid', 'value' => '{{key}}']]]],
			'keep in bulk mode' => [['keep' => ['fields' => ['identifier']], 'bulk' => true, 'match' => [['property' => 'uuid', 'value' => '{{key}}']]]],
		];
	}//end refusedSyncConfigurations()

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedSyncConfigurations')]
	public function testAMalformedSyncOptionIsRefused(array $overrides): void {
		$this->expectException(UnexpectedValueException::class);

		$this->node()->validateConfig($this->config($overrides));
	}//end testAMalformedSyncOptionIsRefused()

	public function testSyncOptionsHaveNoMeaningForADelete(): void {
		$this->expectException(UnexpectedValueException::class);

		$this->node()->validateConfig(['register' => 'r', 'schema' => 's', 'operation' => 'delete', 'confirmDelete' => true, 'match' => [['property' => 'a', 'value' => 'b']], 'compare' => 'semantic']);
	}//end testSyncOptionsHaveNoMeaningForADelete()
	public function testADryRunOfAReadThenWriteFlowReadsTheSourceAndCountsWouldCreateUpdateUnchanged(): void {
		$source = new SyncSourceReadNode('source');
		$source->records = $this->items();
		$write = $this->node();
		$nodes = ['source' => $source, 'openregister.object-write' => $write];
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturnCallback(static fn (string $type): IFlowNode => $nodes[$type]);

		$flow = [
			'id' => 'sync',
			'nodes' => [
				['id' => 'read', 'type' => 'source'],
				['id' => 'write', 'type' => 'openregister.object-write', 'config' => $this->config(['compare' => 'semantic', 'keep' => ['fields' => ['identifier']]])],
			],
			'edges' => [['id' => 'e1', 'from' => 'read', 'to' => 'write']],
		];
		$start = new FlowRunStart(
			flow: $flow,
			store: new FlowRunMarkingStore(run: new FlowRun()),
			subject: new ObjectEntity(),
			dispatcher: new PreviewStepDispatcher(registry: $registry)
		);

		$result = (new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class)))
			->run(start: $start->withContext(context: ['runAs' => 'alice', FlowStepReport::CONTEXT_KEY => new FlowStepReport()]));
		$summary = (new FlowRunOutcomeSummary())->summarize(log: $result['log']);

		self::assertSame('completed', $result['status']);
		self::assertSame(1, $source->runs, 'the dry run reads the source');
		self::assertSame([], $this->writes, 'the dry run writes nothing');
		self::assertSame(1, $summary['outcomes']['created']);
		self::assertSame(1, $summary['outcomes']['updated']);
		self::assertSame(1, $summary['outcomes']['unchanged']);
		self::assertSame(1, $summary['steps']['write']['outcomes']['unchanged']);
	}//end testADryRunOfAReadThenWriteFlowReadsTheSourceAndCountsWouldCreateUpdateUnchanged()
}//end class
