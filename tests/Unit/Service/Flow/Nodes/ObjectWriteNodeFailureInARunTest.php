<?php

/**
 * An object-write failure, seen from the run that carries the step.
 *
 * ObjectWriteNodeTest proves the node throws when a write fails. These tests
 * take the next step: the real node runs inside the real FlowEngine, so the
 * spec's claims about the run itself (its status, its log and the step's
 * onError policy) are asserted rather than inferred.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

/**
 * A run subject whose marking is a plain property.
 */
class ObjectWriteRunSubject {

	/**
	 * The run's marking.
	 *
	 * @var array<string, int>
	 */
	public $marking = [];
}//end class

/**
 * Runs the `write` step on the real object-write node and records every other step.
 *
 * It hands the node the step's onError policy the way RegistryStepDispatcher
 * does, so a node that isolates failures per item sees the same context it
 * sees in production.
 */
class ObjectWriteRunDispatcher implements FlowStepDispatcher {

	/**
	 * Step ids in the order they ran.
	 *
	 * @var array<int, string>
	 */
	public array $dispatched = [];

	/**
	 * @param ObjectWriteNode                  $node    The node under test.
	 * @param array<int, array<string, mixed>> $records The items the `fan` step hands on.
	 */
	public function __construct(
		private readonly ObjectWriteNode $node,
		private readonly array $records = [['title' => 'A case']],
	) {
	}//end __construct()

	public function dispatch(array $step, array $items, array $context): array {
		$id = (string)($step['id'] ?? '');
		$this->dispatched[] = $id;

		if ($id === 'fan') {
			return array_map(static fn (array $json): array => FlowItems::item(json: $json), $this->records);
		}

		if ($id !== 'write') {
			return $items;
		}

		$context['runAs'] = 'alice';
		$context['stepOnError'] = ($step['onError'] ?? null);
		$context['stepId'] = $id;

		return $this->node->execute(new FlowNodeCall(items: $items, config: (array)($step['config'] ?? []), context: $context));
	}//end dispatch()
}//end class

class ObjectWriteNodeFailureInARunTest extends TestCase {

	/** @var MockObject&ObjectService */
	private $objects;

	/** @var MockObject&SchemaMapper */
	private $schemas;

	/**
	 * The node under test.
	 *
	 * @var ObjectWriteNode
	 */
	private ObjectWriteNode $node;

	/**
	 * The schema the steps write under.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	protected function setUp(): void {
		parent::setUp();

		$register = new Register();
		$register->setId(1);
		$register->setSlug('cases');

		$this->schema = new Schema();
		$this->schema->setId(2);
		$this->schema->setSlug('case');

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAs')->willReturnCallback(
			static fn (IUser $user, callable $operation) => $operation()
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->schemas->method('findBySlugInIds')->willReturn($this->schema);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(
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
			static function (string $text, array $parameters = []): string {
				if ($parameters === []) {
					return $text;
				}

				return vsprintf($text, $parameters);
			}
		);

		$this->node = new ObjectWriteNode(
			new ObjectWriteStores($this->objects, $registers, $this->schemas),
			new ObjectWritePlatform($userManager, $appConfig),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);

	}//end setUp()

	/**
	 * A flow of a `fan` step, a `write` step and a `tail` step.
	 *
	 * @param array<string, mixed> $config  Overrides for the write step's config.
	 * @param string|null          $onError The write step's onError policy.
	 *
	 * @return array<string, mixed>
	 */
	private function flow(array $config, ?string $onError): array {
		$write = [
			'id' => 'write',
			'type' => 'openregister.object-write',
			'config' => array_merge(
				[
					'register' => 'cases',
					'schema' => 'case',
					'operation' => ObjectWriteNode::OP_CREATE,
					'fields' => ['title' => '{{title}}'],
				],
				$config
			),
		];
		if ($onError !== null) {
			$write['onError'] = $onError;
		}

		return [
			'id' => 'object-write-in-a-run',
			'nodes' => [['id' => 'fan', 'type' => 'test.step'], $write, ['id' => 'tail', 'type' => 'test.step']],
			'edges' => [
				['id' => 'fan-write', 'from' => 'fan', 'to' => 'write'],
				['id' => 'write-tail', 'from' => 'write', 'to' => 'tail'],
			],
		];
	}//end flow()

	/**
	 * Run the flow on a fresh subject.
	 *
	 * @param array<string, mixed>     $flow   The flow.
	 * @param ObjectWriteRunDispatcher $runner The dispatcher.
	 *
	 * @return array<string, mixed> The run result.
	 */
	private function runFlow(array $flow, ObjectWriteRunDispatcher $runner): array {
		$engine = new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class));

		return $engine->run(
			start: new FlowRunStart(flow: $flow, store: new MethodMarkingStore(false, 'marking'), subject: new ObjectWriteRunSubject(), dispatcher: $runner)
		);
	}//end runFlow()

	/**
	 * The run log entry of the write step.
	 *
	 * @param array<string, mixed> $result The run result.
	 *
	 * @return array<string, mixed>
	 */
	private function writeEntry(array $result): array {
		foreach (($result['log'] ?? []) as $entry) {
			if (($entry['transition'] ?? null) === 'write') {
				return $entry;
			}
		}

		$this->fail('The run log has no entry for the write step: ' . json_encode($result['log'] ?? null));
	}//end writeEntry()

	private function rejectWithValidationError(string $message): void {
		$this->objects->method('saveObject')->willThrowException(new ValidationException($message));
	}//end rejectWithValidationError()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-rejected-write-surfaces-as-a-step-failure
	 *
	 * @return void
	 */
	public function testARejectedWriteUnderStopFailsTheRunAndLogsTheValidationError(): void {
		$this->rejectWithValidationError('The required property (title) is missing');
		$runner = new ObjectWriteRunDispatcher($this->node);

		$result = $this->runFlow($this->flow([], FlowEngine::ON_ERROR_STOP), $runner);

		$this->assertNotSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertSame(['fan', 'write'], $runner->dispatched, 'nothing after the failed write ran');
		$entry = $this->writeEntry($result);
		$this->assertSame('failed', $entry['status']);
		$this->assertStringContainsString('The required property (title) is missing', (string)$entry['error']);
	}//end testARejectedWriteUnderStopFailsTheRunAndLogsTheValidationError()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-the-onerror-policy-is-honoured
	 *
	 * @return void
	 */
	public function testARejectedWriteUnderContinueCarriesOnAndKeepsTheFailureInTheLog(): void {
		$this->rejectWithValidationError('The required property (title) is missing');
		$runner = new ObjectWriteRunDispatcher($this->node);

		$result = $this->runFlow($this->flow([], FlowEngine::ON_ERROR_CONTINUE), $runner);

		$this->assertSame(['fan', 'write', 'tail'], $runner->dispatched, 'the run continued past the failed step');
		$this->assertSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertStringContainsString(
			'The required property (title) is missing',
			(string)json_encode($this->writeEntry($result)),
			'the failure is still recorded on the write step\'s log entry'
		);
	}//end testARejectedWriteUnderContinueCarriesOnAndKeepsTheFailureInTheLog()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-validation-error-reaches-the-run-log
	 *
	 * @return void
	 */
	public function testTheValidatorsMessageForTheMissingPropertyReachesTheRunLog(): void {
		$this->rejectWithValidationError('Object does not have the required property "caseNumber"');
		$runner = new ObjectWriteRunDispatcher($this->node);

		$result = $this->runFlow($this->flow([], null), $runner);

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertStringContainsString('caseNumber', (string)$this->writeEntry($result)['error']);
		$this->assertStringContainsString('caseNumber', (string)$result['error']);
	}//end testTheValidatorsMessageForTheMissingPropertyReachesTheRunLog()

	/**
	 * The schema resolves (by id, without the organisation filter), and it is
	 * the write under the run owner, with multitenancy on, that the store
	 * refuses. The step fails rather than writing.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-a-schema-outside-the-owners-organisation-fails-the-step
	 *
	 * @return void
	 */
	public function testAWriteIntoASchemaOfAnotherOrganisationFailsTheStep(): void {
		$this->schemas->method('find')->willReturn($this->schema);
		$multitenancy = [];
		$this->objects->method('saveObject')->willReturnCallback(
			static function (
				array|ObjectEntity $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			) use (&$multitenancy): ObjectEntity {
				$multitenancy[] = $_multitenancy;
				throw new DoesNotExistException('The schema belongs to another organisation');
			}
		);
		$runner = new ObjectWriteRunDispatcher($this->node);

		$result = $this->runFlow($this->flow(['schema' => '2'], FlowEngine::ON_ERROR_STOP), $runner);

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertSame('failed', $this->writeEntry($result)['status']);
		$this->assertSame(['fan', 'write'], $runner->dispatched);
		$this->assertNotSame([], $multitenancy, 'the write was attempted through the store');
		$this->assertNotContains(false, $multitenancy, 'the organisation filter was never switched off for the write');
	}//end testAWriteIntoASchemaOfAnotherOrganisationFailsTheStep()

	/**
	 * @spec openspec/specs/flow-object-write-node/spec.md#scenario-exceeding-the-cap-honours-onerror
	 *
	 * @return void
	 */
	public function testExceedingTheCapUnderDeadLetterDeadLettersTheRun(): void {
		$this->objects->method('saveObject')->willReturn(new ObjectEntity());
		$records = [];
		for ($i = 0; $i < 12; $i++) {
			$records[] = ['title' => 'case ' . $i];
		}

		$runner = new ObjectWriteRunDispatcher($this->node, $records);

		$result = $this->runFlow($this->flow(['maxWrites' => 10], FlowEngine::ON_ERROR_DEAD_LETTER), $runner);

		$this->assertSame(FlowEngine::STATUS_DEAD_LETTER, $result['status']);
		$this->assertNotSame(FlowEngine::STATUS_COMPLETED, $result['status']);
		$this->assertSame(['fan', 'write'], $runner->dispatched, 'the tail never saw a partial item list');
		$this->assertMatchesRegularExpression('/\b10\b/', (string)$result['error']);
	}//end testExceedingTheCapUnderDeadLetterDeadLettersTheRun()
}//end class
