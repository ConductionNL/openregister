<?php

/**
 * Unit tests for FlowWiring.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\FacetWeekNumberingInterface;
use OCA\OpenRegister\Service\Object\FacetWeekNumbering;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleFinalStatesInterface;
use OCA\OpenRegister\Service\Flow\CodeRunnerClient;
use OCA\OpenRegister\Service\Flow\CodeRunnerClientInterface;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNode;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNodeInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleFinalStateResolver;
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectQuotaInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PartyParentInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStatesKeeper;
use OCA\OpenRegister\Service\Party\PartyParent;
use OCA\OpenRegister\Kernel\Contracts\Core\UnreadCountsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SaveBoundaryInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ElevationAttributionInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationAttribution;
use OCA\OpenRegister\Service\Interaction\UnreadCountCalculator;
use OCA\OpenRegister\Service\Quota\ObjectQuotaService;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStore;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStoreInterface;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusalReportInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ScheduleRefusalsInterface;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusals;
use OCA\OpenRegister\Kernel\Contracts\Core\BulkRowRefusalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DependentValueCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ContactMatchCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ApprovalPositionFormCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWatchMarkersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RunnableActionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessingReadsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\TaskGaugeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\RecentLensInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteElevationInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\PartyRecipientsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaFormDependentsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaRenameWarningsInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowNamingDocumentsInterface;
use OCA\OpenRegister\Service\Flow\FlowNamingDocuments;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectWatchersInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TaskRowSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OverdueTaskSourceInterface;
use OCA\OpenRegister\Service\Task\OverdueOpenTasks;
use OCA\OpenRegister\Service\AutomationRecordWriter;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BuiltInToolProvidersInterface;
use OCA\OpenRegister\Mcp\BuiltIn\FlowBuiltInToolProviders;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowConsentParking;
use OCA\OpenRegister\Service\Flow\FlowConsentSweepInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\Flow\FlowRegistrar;
use OCA\OpenRegister\Service\Flow\FlowRunAsScope;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowRunSignalInterface;
use OCA\OpenRegister\Service\Flow\FlowRunSignalService;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuard;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Search\FlowTasksProvider;
use OCA\OpenRegister\Service\Flow\FlowTriggerRenameCheck;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNode;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNode;
use OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalKinds;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalKindsInterface;
use OCA\OpenRegister\Service\Form\FormDependentsCheck;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use OCA\OpenRegister\Service\Interaction\ReadHistoryService;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecompute;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use OCA\OpenRegister\Service\Flow\Timer\TermDiagnostic;
use OCA\OpenRegister\Service\Flow\Timer\TermDiagnosticInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinitionsInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendars;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionWriteElevation;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionList;
use OCA\OpenRegister\Listener\DependentValueListener;
use OCA\OpenRegister\Service\Dmn\DecisionTableBulkGuard;
use OCA\OpenRegister\Service\ContactMatchingService;
use OCA\OpenRegister\Service\Party\PartyRecipients;
use OCA\OpenRegister\Service\Party\PartyIndicatorGuard;
use OCA\OpenRegister\Service\Rules\ExpressionDefaults;
use OCA\OpenRegister\Service\Party\PartySearchInterface;
use OCA\OpenRegister\Service\Party\PartySearchService;
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCA\OpenRegister\Service\SequenceService;
use OCA\OpenRegister\Kernel\Contracts\Processes\SequenceServiceInterface;
use OCA\OpenRegister\Service\Task\ApprovalPositionFormGuard;
use OCA\OpenRegister\Service\Task\TaskCalendarDocument;
use OCA\OpenRegister\Service\Task\TaskCalendarDocumentInterface;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskMetricsProvider;
use OCA\OpenRegister\Service\TaskService;
use OCA\OpenRegister\Contract\ObjectTaskReaderInterface;
use OCA\OpenRegister\Service\Task\ObjectTaskReader;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectDateEventsSourceInterface;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedService;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleTransitionInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Kernel\Contracts\SaveWarningsInterface;
use OCA\OpenRegister\Service\Rules\SaveWarnings;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTaskWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTaskInboxWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunnableGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegistryStepDispatcher::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\BindingMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ContractBindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRegistrar::class)]
final class FlowWiringTest extends TestCase {

	/**
	 * The factories registered, by service name.
	 *
	 * @var array<string, callable>
	 */
	private array $factories = [];

	/**
	 * The container the factories resolve from.
	 *
	 * @var ContainerInterface
	 */
	private ContainerInterface $container;

	/**
	 * The services the container hands out, by name.
	 *
	 * @var array<string, object>
	 */
	private array $services = [];

	/**
	 * Aliases registered, keyed by the contract.
	 *
	 * @var array<string, string>
	 */
	private array $aliases = [];

	/**
	 * Search providers registered, in order.
	 *
	 * @var array<int, string>
	 */
	private array $searchProviders = [];

	/**
	 * Register the wiring against a recording context.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory, bool $shared = true): void {
				$this->factories[$name] = $factory;
			}
		);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target): void {
				$this->aliases[$alias] = $target;
			}
		);
		$context->method('registerSearchProvider')->willReturnCallback(
			function (string $class): void {
				$this->searchProviders[] = $class;
			}
		);

		$this->services = [
			FlowAccess::class => $this->createMock(FlowAccess::class),
			FlowServiceInterface::class => $this->createMock(FlowServiceInterface::class),
			FlowNodeRegistryInterface::class => $this->createMock(FlowNodeRegistryInterface::class),
			FlowRunAsScope::class => $this->createMock(FlowRunAsScope::class),
		];
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(fn (string $id): object => $this->services[$id]);

		FlowWiring::register($context);
	}//end setUp()

	/**
	 * Read a private property of an object.
	 *
	 * @param object $object The object.
	 * @param string $name   The property name.
	 *
	 * @return mixed The value.
	 */
	private static function field(object $object, string $name): mixed {
		return (new ReflectionProperty($object, $name))->getValue($object);
	}//end field()

	/**
	 * Exactly these services are registered, in order.
	 *
	 * @return void
	 */
	public function testItRegistersTheServicesInOrder(): void {
		self::assertSame(
			[
				FlowRunAuthorization::class,
				FlowRunnableGuard::class,
				FlowRunContext::class,
				FlowStepDispatcher::class,
				LifecycleActionContext::class,
				AutoTransitionPass::class,
				TaskInboxService::class,
				PortalPartyResolver::class,
				TaskService::class,
			],
			array_keys($this->factories)
		);
	}//end testItRegistersTheServicesInOrder()

	/**
	 * The task row port of the notifier (Notifications) is answered by the task inbox (Processes).
	 *
	 * @return void
	 */
	public function testTheTaskRowPortIsAnsweredByTheTaskInbox(): void {
		self::assertSame(TaskInboxService::class, ($this->aliases[TaskRowSourceInterface::class] ?? null));
		self::assertTrue(is_a(TaskInboxService::class, TaskRowSourceInterface::class, true));
	}//end testTheTaskRowPortIsAnsweredByTheTaskInbox()

	/**
	 * The scheduled task sweep's candidate port is answered by the open overdue tasks query.
	 *
	 * @return void
	 */
	public function testTheOverdueTaskPortIsAnsweredByTheOverdueTaskQuery(): void {
		self::assertSame(OverdueOpenTasks::class, ($this->aliases[OverdueTaskSourceInterface::class] ?? null));
		self::assertTrue(is_a(OverdueOpenTasks::class, OverdueTaskSourceInterface::class, true));
	}//end testTheOverdueTaskPortIsAnsweredByTheOverdueTaskQuery()

	/**
	 * The run-record port of the notification dispatcher (Notifications) is answered by Processes.
	 *
	 * The watcher ports are bound by the Notifications area itself (NotificationsServiceBindings).
	 *
	 * @return void
	 */
	public function testTheNotificationPortsAreAnsweredByProcesses(): void {
		self::assertSame(AutomationRecordWriter::class, ($this->aliases[NotificationRunRecorderInterface::class] ?? null));
		self::assertTrue(is_a(AutomationRecordWriter::class, NotificationRunRecorderInterface::class, true));
		self::assertArrayNotHasKey(ObjectWatchersInterface::class, $this->aliases);
	}//end testTheNotificationPortsAreAnsweredByProcesses()

	/**
	 * The flow tasks search provider is registered here, by the component that owns it.
	 *
	 * @return void
	 */
	public function testItRegistersTheFlowTasksSearchProvider(): void {
		self::assertSame([FlowTasksProvider::class], $this->searchProviders);
	}//end testItRegistersTheFlowTasksSearchProvider()

	/**
	 * The run authorization is built on the container's flow access.
	 *
	 * @return void
	 */
	public function testTheFieldRulesPortIsAnsweredByTheStateResolver(): void {
		self::assertSame(StateFieldRuleResolver::class, ($this->aliases[FieldRulesSourceInterface::class] ?? null));
		self::assertTrue(is_a(StateFieldRuleResolver::class, FieldRulesSourceInterface::class, true));
	}//end testTheFieldRulesPortIsAnsweredByTheStateResolver()

	/**
	 * The calendar and webhook trigger nodes are bound by their own area, not by the Configuration map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testTheCalendarAndWebhookTriggerNodesAreBoundByTheFlowArea(): void {
		self::assertSame(TriggerCalendarNode::class, (FlowWiring::bindings()[TriggerCalendarNodeInterface::class] ?? null));
		self::assertSame(TriggerWebhookNode::class, (FlowWiring::bindings()[TriggerWebhookNodeInterface::class] ?? null));
		self::assertTrue(is_a(TriggerCalendarNode::class, TriggerCalendarNodeInterface::class, true));
		self::assertTrue(is_a(TriggerWebhookNode::class, TriggerWebhookNodeInterface::class, true));
		self::assertArrayNotHasKey(TriggerCalendarNodeInterface::class, ContractBindings::bindings());
		self::assertArrayNotHasKey(TriggerWebhookNodeInterface::class, ContractBindings::bindings());
	}//end testTheCalendarAndWebhookTriggerNodesAreBoundByTheFlowArea()

	/**
	 * The read history port is answered by the read history service.
	 *
	 * @return void
	 */
	public function testTheReadHistoryPortIsAnsweredByTheReadHistoryService(): void {
		self::assertSame(ReadHistoryService::class, (FlowWiring::bindings()[ReadHistoryInterface::class] ?? null));
		self::assertTrue(is_a(ReadHistoryService::class, ReadHistoryInterface::class, true));
		self::assertSame(ReadHistoryInterface::REASON_UNAVAILABLE, ReadHistoryService::REASON_UNAVAILABLE);
	}//end testTheReadHistoryPortIsAnsweredByTheReadHistoryService()

	/**
	 * The request's save warnings are bound inside the Processes area, to the one collector.
	 *
	 * @return void
	 */
	public function testTheSaveWarningsPortIsAnsweredByTheRequestCollector(): void {
		self::assertSame(SaveWarnings::class, (FlowWiring::bindings()[SaveWarningsInterface::class] ?? null));
		self::assertTrue(is_a(SaveWarnings::class, SaveWarningsInterface::class, true));
		self::assertArrayNotHasKey(SaveWarningsInterface::class, ContractBindings::bindings());
	}//end testTheSaveWarningsPortIsAnsweredByTheRequestCollector()

	/**
	 * The code step and its runner client are bound by the flow component itself, not by ContractBindings.
	 *
	 * @return void
	 */
	public function testTheCodeStepAndItsRunnerAreBoundByTheFlowComponent(): void {
		self::assertSame(CodeNode::class, (FlowWiring::bindings()[CodeNodeInterface::class] ?? null));
		self::assertSame(CodeRunnerClient::class, (FlowWiring::bindings()[CodeRunnerClientInterface::class] ?? null));
		self::assertTrue(is_a(CodeNode::class, CodeNodeInterface::class, true));
		self::assertTrue(is_a(CodeRunnerClient::class, CodeRunnerClientInterface::class, true));
	}//end testTheCodeStepAndItsRunnerAreBoundByTheFlowComponent()

	/**
	 * The render's expression port is answered by the calculation evaluator, through its own interface.
	 *
	 * @return void
	 */
	public function testTheExpressionPortIsAnsweredByTheCalculationEvaluator(): void {
		self::assertSame(CalculationEvaluator::class, (FlowWiring::bindings()[ExpressionEvaluatorInterface::class] ?? null));
		self::assertTrue(is_a(CalculationEvaluatorInterface::class, ExpressionEvaluatorInterface::class, true));
		self::assertTrue(is_a(CalculationEvaluator::class, ExpressionEvaluatorInterface::class, true));
	}//end testTheExpressionPortIsAnsweredByTheCalculationEvaluator()

	/**
	 * The Core current-run port is answered by the shared run context, so the delete guard reads the one ambient stack.
	 *
	 * @return void
	 */
	public function testTheCurrentRunPortIsAnsweredByTheSharedRunContext(): void {
		self::assertSame(FlowRunContext::class, ($this->aliases[CurrentFlowRunInterface::class] ?? null));
		self::assertArrayHasKey(FlowRunContext::class, $this->factories);
		self::assertTrue(is_a(FlowRunContext::class, CurrentFlowRunInterface::class, true));
	}//end testTheCurrentRunPortIsAnsweredByTheSharedRunContext()

	/**
	 * The Core expression-defaults port is answered by the rules engine's implementation.
	 *
	 * @return void
	 */
	public function testTheExpressionDefaultsPortIsAnsweredByTheRulesEngine(): void {
		self::assertSame(ExpressionDefaults::class, ($this->aliases[ExpressionDefaultsInterface::class] ?? null));
		self::assertTrue(is_a(ExpressionDefaults::class, ExpressionDefaultsInterface::class, true));
	}//end testTheExpressionDefaultsPortIsAnsweredByTheRulesEngine()

	/**
	 * Core's facet week relabelling is answered by the Processes calendar numbering.
	 *
	 * @return void
	 */
	public function testTheFacetWeekNumberingPortIsAnsweredByTheWorkingCalendars(): void {
		self::assertSame(FacetWeekNumbering::class, ($this->aliases[FacetWeekNumberingInterface::class] ?? null));
		self::assertTrue(is_a(FacetWeekNumbering::class, FacetWeekNumberingInterface::class, true));
	}//end testTheFacetWeekNumberingPortIsAnsweredByTheWorkingCalendars()

	/**
	 * The Core render port Processes answers is answered by the service that keeps the state.
	 *
	 * The unread marker is Core's own read state, bound in Core's map; the watch marker is
	 * bound by the Notifications area, which owns the watcher service.
	 *
	 * @return void
	 */
	public function testTheRenderMarkerPortsAreAnsweredByTheInteractionServices(): void {
		self::assertSame(ObjectActionList::class, ($this->aliases[RunnableActionsInterface::class] ?? null));
		self::assertTrue(is_a(ObjectActionList::class, RunnableActionsInterface::class, true));
		self::assertArrayNotHasKey(ObjectWatchMarkersInterface::class, $this->aliases);
	}//end testTheRenderMarkerPortsAreAnsweredByTheInteractionServices()

	/**
	 * The schedule flow store, the current-run port, the sequence service, the node rights map, the calendar link, transition-in-flight,
	 * write elevation, date events, task row, watcher and run-record ports, the schema rename and form dependents checks, the built-in tool
	 * providers, the lifecycle transition and expression-defaults ports and the area's own interfaces are bound, and only these aliases are registered.
	 * The Core save-rule ports are answered by the decision-table guard and the dependent-value rule.
	 *
	 * @return void
	 */
	public function testTheSaveRulePortsAreAnsweredByTheRulesEngine(): void {
		self::assertSame(DecisionTableBulkGuard::class, ($this->aliases[BulkRowRefusalsInterface::class] ?? null));
		self::assertTrue(is_a(DecisionTableBulkGuard::class, BulkRowRefusalsInterface::class, true));
		self::assertSame(DependentValueListener::class, ($this->aliases[DependentValueCheckInterface::class] ?? null));
		self::assertTrue(is_a(DependentValueListener::class, DependentValueCheckInterface::class, true));
	}//end testTheSaveRulePortsAreAnsweredByTheRulesEngine()

	/**
	 * The contact-match cache a save clears is answered by contact matching itself.
	 *
	 * @return void
	 */
	public function testTheContactMatchCachePortIsAnsweredByContactMatching(): void {
		self::assertSame(ContactMatchingService::class, ($this->aliases[ContactMatchCacheInterface::class] ?? null));
		self::assertTrue(is_a(ContactMatchingService::class, ContactMatchCacheInterface::class, true));
	}//end testTheContactMatchCachePortIsAnsweredByContactMatching()

	/**
	 * Every port the flow area answers for another area is bound, and only these aliases are registered.
	 *
	 * @return void
	 */
	public function testTheScheduleFlowStoreAndTheProcessingReadsAreBound(): void {
		self::assertSame(
			[
				FieldRulesSourceInterface::class           => StateFieldRuleResolver::class,
				CurrentFlowRunInterface::class             => FlowRunContext::class,
				ScheduleFlowStoreInterface::class          => ScheduleFlowStore::class,
				ScheduleRefusalReportInterface::class      => ScheduleRefusals::class,
				ScheduleRefusalsInterface::class           => ScheduleRefusals::class,
				SequenceServiceInterface::class            => SequenceService::class,
				NodeRightsMapInterface::class              => FlowNodeRightsGuard::class,
				ProcessingReadsInterface::class            => ReadHistoryService::class,
				TaskGaugeInterface::class                  => TaskMetricsProvider::class,
				LifecycleFinalStatesInterface::class       => LifecycleFinalStateResolver::class,
				ReadHistoryInterface::class                => ReadHistoryService::class,
				RecentLensInterface::class                 => ReadHistoryService::class,
				TransitionInFlightInterface::class         => LifecycleActionContext::class,
				WriteElevationInterface::class             => ObjectActionWriteElevation::class,
				ObjectDateEventsSourceInterface::class     => ObjectCalendarFeedService::class,
				TaskRowSourceInterface::class              => TaskInboxService::class,
				OverdueTaskSourceInterface::class          => OverdueOpenTasks::class,
				NotificationRunRecorderInterface::class    => AutomationRecordWriter::class,
				SchemaRenameWarningsInterface::class       => FlowTriggerRenameCheck::class,
				FlowNamingDocumentsInterface::class        => FlowNamingDocuments::class,
				SchemaFormDependentsInterface::class       => FormDependentsCheck::class,
				ApprovalPositionFormCheckInterface::class  => ApprovalPositionFormGuard::class,
				BuiltInToolProvidersInterface::class       => FlowBuiltInToolProviders::class,
				ExpressionEvaluatorInterface::class        => CalculationEvaluator::class,
				PartyRecipientsInterface::class            => PartyRecipients::class,
				PublicationRefusalInterface::class         => PartyIndicatorGuard::class,
				FlowRunSignalInterface::class              => FlowRunSignalService::class,
				LockObjectNodeInterface::class             => LockObjectNode::class,
				HarvestSourceNodeInterface::class          => HarvestSourceNode::class,
				McpClientNodeInterface::class              => McpClientNode::class,
				\OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface::class => \OCA\OpenRegister\Service\Flow\StoredFlowWriter::class,
				TriggerWebhookNodeInterface::class         => TriggerWebhookNode::class,
				CodeNodeInterface::class                   => CodeNode::class,
				CodeRunnerClientInterface::class           => CodeRunnerClient::class,
				TagObjectNodeInterface::class              => TagObjectNode::class,
				WriteFileNodeInterface::class              => WriteFileNode::class,
				SurveyInviteNodeInterface::class           => SurveyInviteNode::class,
				AuditTrailNodeInterface::class             => AuditTrailNode::class,
				ExtendInputNodeInterface::class            => ExtendInputNode::class,
				PrincipalKindsInterface::class             => PrincipalKinds::class,
				CalendarRecomputeInterface::class          => CalendarRecompute::class,
				FacetWeekNumberingInterface::class         => FacetWeekNumbering::class,
				TermDiagnosticInterface::class             => TermDiagnostic::class,
				\OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface::class => \OCA\OpenRegister\Service\Flow\ConfigurationFlowTransfer::class,
				WorkingCalendarDefinitionsInterface::class => WorkingCalendars::class,
				TaskCalendarDocumentInterface::class       => TaskCalendarDocument::class,
				PartySearchInterface::class                => PartySearchService::class,
				FlowConsentSweepInterface::class           => FlowConsentParking::class,
				LifecycleTransitionInterface::class        => TransitionEngine::class,
				\OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface::class => \OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMove::class,
				\OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface::class => \OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks::class,
				\OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface::class => \OCA\OpenRegister\Service\Lifecycle\LifecycleTransientInputs::class,
				\OCA\OpenRegister\Kernel\Contracts\LifecycleActionsInterface::class => TransitionEngine::class,
				\OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface::class => TransitionEngine::class,
				ExpressionDefaultsInterface::class         => ExpressionDefaults::class,
				RunnableActionsInterface::class            => ObjectActionList::class,
				BulkRowRefusalsInterface::class            => DecisionTableBulkGuard::class,
				DependentValueCheckInterface::class        => DependentValueListener::class,
				ContactMatchCacheInterface::class          => ContactMatchingService::class,
				ObjectQuotaInterface::class                => ObjectQuotaService::class,
				PartyParentInterface::class                => PartyParent::class,
				LifecycleStatesKeeperInterface::class      => LifecycleStatesKeeper::class,
				\OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleStatesQueryInterface::class => LifecycleStatesKeeper::class,
				UnreadCountsInterface::class               => UnreadCountCalculator::class,
				SaveBoundaryInterface::class               => AutoTransitionPass::class,
				ElevationAttributionInterface::class       => ObjectActionElevationAttribution::class,
				\OCA\OpenRegister\Kernel\Contracts\BusinessTimeInterface::class => \OCA\OpenRegister\Service\Flow\Timer\BusinessTime::class,
				SaveWarningsInterface::class               => SaveWarnings::class,
				\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNodeInterface::class => \OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode::class,
				ObjectTaskReaderInterface::class           => ObjectTaskReader::class,
			],
			$this->aliases
		);
		self::assertSame(expected: FlowWiring::bindings(), actual: FlowRegistrar::bindings());
	}//end testTheScheduleFlowStoreAndTheProcessingReadsAreBound()

	/**
	 * The Core save-boundary port is answered by the shared automatic-transition pass, so ObjectService opens and closes the one request-scoped boundary.
	 *
	 * @return void
	 */
	public function testTheSaveBoundaryPortIsAnsweredByTheSharedAutoTransitionPass(): void {
		self::assertSame(AutoTransitionPass::class, ($this->aliases[SaveBoundaryInterface::class] ?? null));
		self::assertArrayHasKey(AutoTransitionPass::class, $this->factories);
		self::assertTrue(is_a(AutoTransitionPass::class, SaveBoundaryInterface::class, true));
	}//end testTheSaveBoundaryPortIsAnsweredByTheSharedAutoTransitionPass()

	/**
	 * The audit trail's elevation port is answered by the object-action run, from the frame it opened.
	 *
	 * @return void
	 */
	public function testTheElevationAttributionPortIsAnsweredByTheActionRun(): void {
		self::assertSame(ObjectActionElevationAttribution::class, ($this->aliases[ElevationAttributionInterface::class] ?? null));
		self::assertTrue(is_a(ObjectActionElevationAttribution::class, ElevationAttributionInterface::class, true));
	}//end testTheElevationAttributionPortIsAnsweredByTheActionRun()

	/**
	 * The MCP discovery's port for contributed built-in tool providers is answered by the flow tools.
	 *
	 * @return void
	 */
	public function testTheBuiltInToolPortIsAnsweredByTheFlowTools(): void {
		self::assertSame(FlowBuiltInToolProviders::class, ($this->aliases[BuiltInToolProvidersInterface::class] ?? null));
		self::assertTrue(is_a(FlowBuiltInToolProviders::class, BuiltInToolProvidersInterface::class, true));
	}//end testTheBuiltInToolPortIsAnsweredByTheFlowTools()

	public function testTheRunAuthorizationGetsTheFlowAccess(): void {
		$built = ($this->factories[FlowRunAuthorization::class])($this->container);

		self::assertInstanceOf(FlowRunAuthorization::class, $built);
		self::assertSame($this->services[FlowAccess::class], self::field($built, 'access'));
	}//end testTheRunAuthorizationGetsTheFlowAccess()

	/**
	 * The runnable guard is built on the container's flow service and flow access.
	 *
	 * @return void
	 */
	public function testTheRunnableGuardGetsFlowsAndAccess(): void {
		$built = ($this->factories[FlowRunnableGuard::class])($this->container);

		self::assertInstanceOf(FlowRunnableGuard::class, $built);
		self::assertSame($this->services[FlowServiceInterface::class], self::field($built, 'flows'));
		self::assertSame($this->services[FlowAccess::class], self::field($built, 'access'));
	}//end testTheRunnableGuardGetsFlowsAndAccess()

	/**
	 * The run context factory needs nothing from the container.
	 *
	 * @return void
	 */
	public function testTheRunContextIsBuiltWithoutTheContainer(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		self::assertInstanceOf(FlowRunContext::class, ($this->factories[FlowRunContext::class])($container));
	}//end testTheRunContextIsBuiltWithoutTheContainer()

	/**
	 * The step dispatcher is a registry dispatcher with the registry and scope, and no guard.
	 *
	 * @return void
	 */
	public function testTheStepDispatcherGetsRegistryAndScopeButNoGuard(): void {
		$built = ($this->factories[FlowStepDispatcher::class])($this->container);

		self::assertInstanceOf(RegistryStepDispatcher::class, $built);
		self::assertSame($this->services[FlowNodeRegistryInterface::class], self::field($built, 'registry'));
		self::assertSame($this->services[FlowRunAsScope::class], self::field($built, 'scope'));
		self::assertNull(self::field($built, 'guard'));
	}//end testTheStepDispatcherGetsRegistryAndScopeButNoGuard()

	/**
	 * The map file names each interface once: json_decode would quietly keep only the last of two.
	 *
	 * @return void
	 */
	public function testTheMapFileBindsEachInterfaceOnce(): void {
		$keys = [];
		preg_match_all(
			pattern: '/^\s*"((?:[^"\\\\]|\\\\.)+)"\s*:/m',
			subject: (string) file_get_contents(filename: FlowWiring::MAP_FILE),
			matches: $keys
		);

		self::assertCount(expectedCount: count(value: FlowWiring::bindings()), haystack: $keys[1]);
		self::assertSame(expected: array_unique(array: $keys[1]), actual: $keys[1]);
	}//end testTheMapFileBindsEachInterfaceOnce()

	/**
	 * Every pair in the map binds an existing interface to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryBoundClassImplementsItsInterface(): void {
		foreach (FlowWiring::bindings() as $interface => $class) {
			self::assertTrue(condition: interface_exists(interface: $interface), message: $interface . ' exists');
			self::assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class . ' implements ' . $interface);
		}
	}//end testEveryBoundClassImplementsItsInterface()

	/**
	 * FlowRegistrar hands out the same map FlowWiring reads.
	 *
	 * @return void
	 */
	public function testTheRegistrarHandsOutTheWiringMap(): void {
		self::assertSame(expected: FlowWiring::bindings(), actual: FlowRegistrar::bindings());
		self::assertCount(expectedCount: 69, haystack: FlowWiring::bindings());
	}//end testTheRegistrarHandsOutTheWiringMap()
}//end class
