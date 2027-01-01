<?php

/**
 * Every built-in node type in the palette carries a form declaration.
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

use OCA\OpenRegister\Listener\FlowNodeRegistrationListener;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The sweep enumerates the REGISTRY: the real registration listener, wired
 * with the real node classes, registers into a real FlowNodeRegistry, and
 * every palette entry whose type id starts with `openregister.` must carry
 * `configForm`. A built-in added later without a form turns this red instead
 * of silently joining the raw-JSON set, and no list of node names is kept here.
 *
 * Each node interface the listener's constructor graph asks for is built as
 * the class of the same name without `Interface`, over doubles of its own
 * dependencies, so the walk follows the wiring rather than a directory.
 *
 * @spec openspec/specs/flow-engine/spec.md
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
 */
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodeRegistrationListener::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ActionFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\BoundaryFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\BranchFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\CaseFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\CoordinationFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\CoreFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\DataMappingFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\DataShapingFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\DestinationFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\EvaluationFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\FieldFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\HandOffFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\HumanTaskFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ItemHandlingFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ItemListFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ItemLoopFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\LockFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\MessagingFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectChangeFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectLookupFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\OutputFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\ReshapingFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\RoutingFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\TriggerFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\WaitAndBranchFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\WaitFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\Nodes\CaseAdvanceNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\Nodes\CaseNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\Nodes\CaseOpenNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\Nodes\CaseStepRunner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeTaxonomyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTaxonomyVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ActionInputsNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AwaitSignalNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\DecisionTableNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\EndNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExplodeNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FilterNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowStateNode::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Flow\Nodes\FormFieldsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\IterateNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockStepContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LoopNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MergeNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MessagingNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeFormField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteConfigForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\RouterNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SendEmailNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SendNotificationNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SendTalkMessageNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SetFieldsNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowChildRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SwitchNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagStepConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TaskConfigCommon::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Flow\Nodes\TaskNodeTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TransitionNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UnlockObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskAgentRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskConfigForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskPerformers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\UserTaskServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WaitNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\DateAndWebhookTriggerFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\EnrichFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ItemCombineFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\JoinFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectInteractionFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\OptionalFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\FlowNodes\OutboundFlowNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeIcon::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowPaletteEntry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AggregateNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\CollectNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\DecisionTableConfigFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\EntityReadNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendRunAsOwner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\JoinNode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkPorts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNodeMappingResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MergedBranches::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectFollowNode::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\PortalTaskForm::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TagPorts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Support\NameList::class)]
class FlowNodeFormSweepTest extends TestCase {

	/**
	 * What the IL10N double wraps a translated string in; empty answers with the text as given.
	 *
	 * @var string
	 */
	private string $mark = '';

	public function testEveryBuiltInPaletteEntryCarriesAForm(): void {
		$registry = $this->registryWith(listener: $this->instance(class: FlowNodeRegistrationListener::class, depth: 0));

		$entries = $this->builtInEntries(registry: $registry);

		// The walk itself must reach the built-ins, or an empty palette passes.
		$this->assertGreaterThanOrEqual(19, count($entries), 'the sweep found too few built-in node types to mean anything');
		$this->assertArrayHasKey('openregister.trigger-manual', $entries);
		$this->assertArrayHasKey('openregister.switch', $entries);

		$this->assertEveryEntryHasAForm(entries: $entries);
	}//end testEveryBuiltInPaletteEntryCarriesAForm()

	public function testAnEmptyFormCountsAsADeclaration(): void {
		$entries = $this->builtInEntries(
			registry: $this->registryWith(listener: $this->instance(class: FlowNodeRegistrationListener::class, depth: 0))
		);

		$this->assertSame([], $entries['openregister.switch']['configForm']);
	}//end testAnEmptyFormCountsAsADeclaration()

	public function testEveryLabelAndHelpIsTranslated(): void {
		$this->mark = '§';
		$entries    = $this->builtInEntries(
			registry: $this->registryWith(listener: $this->instance(class: FlowNodeRegistrationListener::class, depth: 0))
		);

		$untranslated = [];
		foreach ($entries as $id => $entry) {
			foreach (($entry['configForm'] ?? []) as $field) {
				foreach (['label', 'help'] as $part) {
					if (isset($field[$part]) === true && str_starts_with((string)$field[$part], '§') === false) {
						$untranslated[] = "{$id}.{$field['key']}.{$part}";
					}
				}
			}
		}

		$this->assertSame([], $untranslated, 'form text shown to an operator without IL10N');
	}//end testEveryLabelAndHelpIsTranslated()

	public function testAFormlessBuiltInIsCaught(): void {
		$formless = new class implements IFlowNode {
			public function getId(): string {
				return 'openregister.formless';
			}

			public function getDisplayName(): string {
				return 'Formless';
			}

			public function getDescription(): string {
				return 'A built-in that describes no form.';
			}

			public function getIcon(): string {
				return '';
			}

			public function isAvailableForScope(int $scope): bool {
				return true;
			}

			public function validateConfig(array $config): void {
			}

			public function execute(FlowNodeCall $call): array {
				return $call->items;
			}
		};

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$registry   = new FlowNodeRegistry($dispatcher, $this->createMock(LoggerInterface::class));
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($formless): void {
				if ($event instanceof RegisterFlowNodesEvent) {
					$event->registerNode($formless);
				}
			}
		);

		$entries = $this->builtInEntries(registry: $registry);
		$this->assertArrayHasKey('openregister.formless', $entries);

		$this->expectException(AssertionFailedError::class);
		$this->assertEveryEntryHasAForm(entries: $entries);
	}//end testAFormlessBuiltInIsCaught()

	/**
	 * The palette entries of both scopes whose type id starts with `openregister.`,
	 * keyed by id. Every registered built-in must appear in at least one scope,
	 * so a node offered in neither cannot slip past the sweep.
	 *
	 * @param FlowNodeRegistry $registry The registry.
	 *
	 * @return array<string, array<string, mixed>> The entries.
	 */
	private function builtInEntries(FlowNodeRegistry $registry): array {
		$entries = [];
		foreach ([IManager::SCOPE_ADMIN, IManager::SCOPE_USER] as $scope) {
			foreach ($registry->palette($scope) as $entry) {
				if (str_starts_with((string)$entry['id'], 'openregister.') === true) {
					$entries[$entry['id']] = $entry;
				}
			}
		}

		foreach ($registry->all() as $node) {
			if (str_starts_with($node->getId(), 'openregister.') === true) {
				$this->assertArrayHasKey($node->getId(), $entries, $node->getId() . ' is registered but in no palette scope');
			}
		}

		ksort($entries);
		return $entries;
	}//end builtInEntries()

	/**
	 * Assert every entry carries a form declaration, possibly empty.
	 *
	 * @param array<string, array<string, mixed>> $entries The entries, keyed by id.
	 *
	 * @return void
	 */
	private function assertEveryEntryHasAForm(array $entries): void {
		$missing = [];
		foreach ($entries as $id => $entry) {
			if (array_key_exists('configForm', $entry) === false || is_array($entry['configForm']) === false) {
				$missing[] = $id;
			}
		}

		$this->assertSame([], $missing, 'built-in node types on the raw-JSON pane: ' . implode(', ', $missing));
	}//end assertEveryEntryHasAForm()

	/**
	 * A registry whose contribution event is handled by the given listener.
	 *
	 * @param FlowNodeRegistrationListener $listener The built-in registration listener.
	 *
	 * @return FlowNodeRegistry The registry.
	 */
	private function registryWith(FlowNodeRegistrationListener $listener): FlowNodeRegistry {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$registry   = new FlowNodeRegistry($dispatcher, $this->createMock(LoggerInterface::class));
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($listener): void {
				$listener->handle($event);
			}
		);

		return $registry;
	}//end registryWith()

	/**
	 * An instance of a class over doubles of its dependencies. A node
	 * interface is built as its concrete class; a final class cannot be
	 * doubled, so it is built the same way.
	 *
	 * @param class-string $class The class.
	 * @param int          $depth How deep the build has gone.
	 *
	 * @return object The instance.
	 */
	private function instance(string $class, int $depth): object {
		$args        = [];
		$constructor = (new ReflectionClass($class))->getConstructor();
		foreach (($constructor?->getParameters() ?? []) as $parameter) {
			if ($parameter->isDefaultValueAvailable() === true) {
				break;
			}

			$type = $parameter->getType();
			$this->assertTrue(
				$type instanceof ReflectionNamedType && $type->isBuiltin() === false && $depth < 10,
				"{$class}: cannot build parameter \${$parameter->getName()}"
			);
			$args[] = $this->dependency(type: $type->getName(), depth: $depth);
		}

		return new $class(...$args);
	}//end instance()

	/**
	 * One dependency: a node built from its interface, a wiring class built
	 * for real, anything else doubled. IL10N answers with the text it is given,
	 * prefixed with the mark when one is set.
	 *
	 * @param class-string $type  The dependency type.
	 * @param int          $depth How deep the build has gone.
	 *
	 * @return object The dependency.
	 */
	private function dependency(string $type, int $depth): object {
		$reflection = new ReflectionClass($type);
		if ($reflection->isInterface() === true && str_ends_with($type, 'NodeInterface') === true) {
			$concrete = substr($type, 0, -strlen('Interface'));
			$this->assertTrue(class_exists($concrete), "{$type} has no node class of the same name");
			return $this->instance(class: $concrete, depth: ($depth + 1));
		}

		if ($reflection->isFinal() === true || str_starts_with($type, 'OCA\\OpenRegister\\Listener\\FlowNodes\\') === true) {
			return $this->instance(class: $type, depth: ($depth + 1));
		}

		$double = $this->createMock($type);
		if ($type === IL10N::class) {
			$mark = $this->mark;
			$double->method('t')->willReturnCallback(
				static fn (string $text, $parameters = []): string => $mark . vsprintf($text, (array)$parameters)
			);
		}

		return $double;
	}//end dependency()
}//end class
