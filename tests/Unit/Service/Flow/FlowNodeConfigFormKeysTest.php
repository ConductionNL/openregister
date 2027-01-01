<?php

/**
 * Every built-in node form describes only keys its node reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCP\IL10N;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * A form field over a key the node never reads looks like it works and
 * changes nothing. This walks every node class in lib/Service/Flow/Nodes that
 * declares a form, rather than a hand-kept list, so a new form is checked the
 * day it lands.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ActionInputsNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailServices::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\AwaitSignalNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\DecisionTableNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\EndNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ExplodeNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\FilterNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowStateNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\IterateNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LoopNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\MergeNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteConfigForm::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\RouterNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SendEmailNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SendNotificationNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SendTalkMessageNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SetFieldsNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowChildRuns::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SwitchNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TransitionNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UnlockObjectNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfigForm::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\WaitNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Flow\Nodes\FormFieldsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockStepContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MessagingNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeFormField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagStepConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TaskConfigCommon::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Flow\Nodes\TaskNodeTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskAgentRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskPerformers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\McpClientNode::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AggregateNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\CollectNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\EntityReadNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendRunAsOwner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkPorts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNodeMappingResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MergedBranches::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectLinking::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteConfigForm::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteWriters::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadForm::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadQueries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteChecks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteLifecycleImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteLifecycleServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOwner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSimulatedValidation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagPorts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Support\NameList::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\DecisionTableConfigFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\JoinNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectFollowNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskForm::class)]
class FlowNodeConfigFormKeysTest extends TestCase {

	/**
	 * The field types the editor knows how to draw: the five the interface
	 * documents, plus `principal` (a user or group picker) that UserTaskNode's
	 * form already uses, and `list` / `object` for filter lists and structures.
	 */
	private const FIELD_TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'principal', 'list', 'object'];

	/**
	 * Every concrete node class that declares a form.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function formNodes(): array {
		$cases = [];
		foreach (glob(__DIR__ . '/../../../../lib/Service/Flow/Nodes/*Node.php') as $file) {
			$class = 'OCA\\OpenRegister\\Service\\Flow\\Nodes\\' . basename($file, '.php');
			if (class_exists($class) === false) {
				continue;
			}

			$reflection = new ReflectionClass($class);
			if ($reflection->isAbstract() === true || $reflection->implementsInterface(IFlowNodeConfigForm::class) === false) {
				continue;
			}

			$cases[$reflection->getShortName()] = [$class];
		}

		ksort($cases);
		return $cases;
	}//end formNodes()

	public function testTheWalkFindsTheFormsThisChangeAdded(): void {
		$found = array_keys(self::formNodes());
		$expected = [
			'TriggerObjectNode', 'TriggerScheduleNode', 'TriggerManualNode', 'EndNode', 'WaitNode', 'FilterNode',
			'MergeNode', 'ExplodeNode', 'IterateNode', 'SubFlowNode', 'AwaitSignalNode', 'SetFieldsNode', 'MapNode',
			'SwitchNode', 'RouterNode', 'LoopNode', 'FlowStateNode', 'ObjectReadNode', 'LinkObjectNode', 'TransitionNode',
			'ActionInputsNode',
		];
		foreach ($expected as $node) {
			$this->assertContains($node, $found);
		}
	}//end testTheWalkFindsTheFormsThisChangeAdded()

	/**
	 * @param class-string $class The node class.
	 *
	 * @return void
	 */
	#[DataProvider('formNodes')]
	public function testEveryFieldNamesAKeyTheNodeReads(string $class): void {
		$node = $this->build(class: $class);
		$this->assertInstanceOf(IFlowNodeConfigKeys::class, $node, $class . ' declares a form but no config keys to check it against');

		$this->assertFieldsWithin(fields: $node->configForm(), keys: $node->configKeys(), node: $class);
	}//end testEveryFieldNamesAKeyTheNodeReads()

	/**
	 * Each new form, field by field: key => [type, required, optionsFrom].
	 *
	 * @return array<string, array{0: string, 1: array<string, array{0: string, 1: bool, 2: string|null}>}>
	 */
	public static function newForms(): array {
		$nodes = 'OCA\\OpenRegister\\Service\\Flow\\Nodes\\';
		return [
			'object trigger names one subject, its filters are lists and structures' => [$nodes . 'TriggerObjectNode', [
				'event' => ['select', true, '/apps/openregister/api/v1/flow/event-catalog'],
				'register' => ['select', true, '/apps/openregister/api/v1/registers'],
				'schema' => ['select', true, '/apps/openregister/api/v1/schemas'],
				'scope' => ['object', false, null],
				'changedFields' => ['list', false, null],
				'transition' => ['object', false, null],
				'ignoreWritesFrom' => ['list', false, null],
			]],
			'schedule needs a cron and an account, and may name a timezone' => [$nodes . 'TriggerScheduleNode', [
				'cron' => ['text', true, null],
				'runAs' => ['text', true, null],
				'timezone' => ['text', false, null],
			]],
			'manual trigger says where to go next and who a case run acts as' => [$nodes . 'TriggerManualNode', [
				'next' => ['text', false, null],
				'runAs' => ['text', false, null],
			]],
			'end' => [$nodes . 'EndNode', [
				'error' => ['boolean', false, null],
				'message' => ['text', false, null],
				'next' => ['text', false, null],
			]],
			'wait' => [$nodes . 'WaitNode', [
				'for' => ['text', false, null],
				'until' => ['text', false, null],
			]],
			'filter' => [$nodes . 'FilterNode', [
				'condition' => ['textarea', true, null],
			]],
			'merge' => [$nodes . 'MergeNode', [
				'mode' => ['text', false, null],
				'key' => ['text', false, null],
				'branchField' => ['text', false, null],
			]],
			'explode' => [$nodes . 'ExplodeNode', [
				'path' => ['text', true, null],
				'as' => ['text', false, null],
				'keepRecord' => ['boolean', false, null],
			]],
			'iterate keeps source and body in the JSON pane' => [$nodes . 'IterateNode', [
				'maxIterations' => ['number', false, null],
				'onLimit' => ['text', false, null],
				'paging' => ['text', false, null],
				'passesPerRun' => ['number', false, null],
				'maxSecondsPerRun' => ['number', false, null],
				'collect' => ['boolean', false, null],
				'replaySafe' => ['boolean', false, null],
			]],
			'sub-flow picks a flow' => [$nodes . 'SubFlowNode', [
				'flowId' => ['select', true, '/apps/openregister/api/v1/flows'],
				'wait' => ['boolean', false, null],
				'fanOut' => ['boolean', false, null],
				'keepItems' => ['boolean', false, null],
			]],
			'edit fields keeps its field maps in the JSON pane' => [$nodes . 'SetFieldsNode', [
				'keepOnlySet' => ['boolean', false, null],
			]],
			'map names a stored mapping' => [$nodes . 'MapNode', [
				'mapping' => ['text', true, null],
			]],
			'switch reads its conditions off its edges' => [$nodes . 'SwitchNode', []],
			'action inputs reads the run, not its config' => [$nodes . 'ActionInputsNode', []],
			'route keeps its rules in the JSON pane' => [$nodes . 'RouterNode', [
				'default' => ['text', false, null],
			]],
			'batch needs a size' => [$nodes . 'LoopNode', [
				'batchSize' => ['number', true, null],
			]],
			'flow state keeps its JSON values in the JSON pane' => [$nodes . 'FlowStateNode', [
				'operation' => ['text', true, null],
				'key' => ['text', false, null],
				'as' => ['text', false, null],
				'from' => ['text', false, null],
				'slots' => ['text', false, null],
				'capacity' => ['number', false, null],
				'leaseSeconds' => ['number', false, null],
				'holder' => ['text', false, null],
				'slot' => ['text', false, null],
			]],
			'object read picks a register and schema' => [$nodes . 'ObjectReadNode', [
				'register' => ['select', true, '/apps/openregister/api/v1/registers'],
				'schema' => ['select', true, '/apps/openregister/api/v1/schemas'],
				'fanOut' => ['boolean', false, null],
				'limit' => ['number', false, null],
				'paged' => ['boolean', false, null],
				'output' => ['text', false, null],
			]],
			'link object names a target or a handoff, neither required alone' => [$nodes . 'LinkObjectNode', [
				'register' => ['select', false, '/apps/openregister/api/v1/registers'],
				'schema' => ['select', false, '/apps/openregister/api/v1/schemas'],
				'relation' => ['text', false, null],
				'handoff' => ['text', false, null],
			]],
			'transition names its action' => [$nodes . 'TransitionNode', [
				'action' => ['text', true, null],
				'object' => ['text', false, null],
			]],
		];
	}//end newForms()

	/**
	 * @param class-string                                          $class    The node class.
	 * @param array<string, array{0: string, 1: bool, 2: string|null}> $expected The fields.
	 *
	 * @return void
	 */
	#[DataProvider('newForms')]
	public function testEachNewFormDescribesItsKeys(string $class, array $expected): void {
		$actual = [];
		foreach ($this->build(class: $class)->configForm() as $field) {
			$this->assertNotSame('', trim((string)($field['help'] ?? '')), "{$field['key']} has no help");
			$actual[$field['key']] = [$field['type'], ($field['required'] ?? false), ($field['optionsFrom'] ?? null)];
		}

		$this->assertSame($expected, $actual);
	}//end testEachNewFormDescribesItsKeys()

	public function testAnEmptyFormIsStillADeclaration(): void {
		$this->assertContains(
			'TriggerManualNode',
			array_keys(self::formNodes()),
			'a node whose only key is optional still declares its form, so the editor can tell "nothing needed" from "nothing declared"'
		);
	}//end testAnEmptyFormIsStillADeclaration()

	public function testABogusFieldIsCaught(): void {
		$this->expectException(AssertionFailedError::class);

		$this->assertFieldsWithin(
			fields: [['key' => 'notRead', 'label' => 'x', 'type' => 'text']],
			keys: ['event'],
			node: 'positive control'
		);
	}//end testABogusFieldIsCaught()

	public function testAnUnknownFieldTypeIsCaught(): void {
		$this->expectException(AssertionFailedError::class);

		$this->assertFieldsWithin(
			fields: [['key' => 'event', 'label' => 'x', 'type' => 'table']],
			keys: ['event'],
			node: 'positive control'
		);
	}//end testAnUnknownFieldTypeIsCaught()

	/**
	 * Assert each field is well formed and over a key the node reads, once.
	 *
	 * @param array<int, array<string, mixed>> $fields The form.
	 * @param array<int, string>               $keys   The node's config keys.
	 * @param string                           $node   The node, for the message.
	 *
	 * @return void
	 */
	private function assertFieldsWithin(array $fields, array $keys, string $node): void {
		$seen = [];
		foreach ($fields as $field) {
			$this->assertContains($field['key'] ?? null, $keys, "{$node}: a field names a key the node does not read");
			$this->assertNotContains($field['key'], $seen, "{$node}: two fields write {$field['key']}");
			$this->assertContains($field['type'] ?? null, self::FIELD_TYPES, "{$node}: {$field['key']} has an unknown field type");
			$this->assertNotSame('', (string)($field['label'] ?? ''), "{$node}: {$field['key']} has no label");
			if (isset($field['optionsFrom']) === true) {
				$this->assertSame('select', $field['type'], "{$node}: {$field['key']} has options but is not a select");
				$this->assertStringStartsWith('/apps/', $field['optionsFrom'], "{$node}: {$field['key']} options are not a reference");
			}

			$seen[] = $field['key'];
		}
	}//end assertFieldsWithin()

	/**
	 * A node built over test doubles of every constructor dependency.
	 *
	 * @param class-string $class The node class.
	 *
	 * @return IFlowNodeConfigForm The node.
	 */
	private function build(string $class): IFlowNodeConfigForm {
		return $this->instance(class: $class, depth: 0);
	}//end build()

	/**
	 * An instance of a class over doubles of its dependencies. A final class
	 * (the nodes' value holders) cannot be doubled, so it is built the same way.
	 *
	 * @param class-string $class The class.
	 * @param int          $depth How deep the build has gone.
	 *
	 * @return object The instance.
	 */
	private function instance(string $class, int $depth): object {
		$args = [];
		$constructor = (new ReflectionClass($class))->getConstructor();
		foreach (($constructor?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType === false || $type->isBuiltin() === true || $depth > 3) {
				$this->markTestIncomplete("{$class}: cannot build parameter \${$parameter->getName()}");
			}

			$args[] = $this->dependency(type: $type->getName(), depth: $depth);
		}

		return new $class(...$args);
	}//end instance()

	/**
	 * A double of one dependency; IL10N answers with the text it is given.
	 *
	 * @param class-string $type  The dependency type.
	 * @param int          $depth How deep the build has gone.
	 *
	 * @return object The double, or a built instance of a final class.
	 */
	private function dependency(string $type, int $depth): object {
		if ((new ReflectionClass($type))->isFinal() === true) {
			return $this->instance(class: $type, depth: ($depth + 1));
		}

		$double = $this->createMock($type);
		if ($type === IL10N::class) {
			$double->method('t')->willReturnCallback(
				static fn (string $text, $parameters = []): string => vsprintf($text, (array)$parameters)
			);
		}

		return $double;
	}//end dependency()
}//end class
