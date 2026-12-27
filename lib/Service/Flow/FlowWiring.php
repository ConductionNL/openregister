<?php

/**
 * The flow service registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStore;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStoreInterface;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusalReportInterface;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusals;
use OCA\OpenRegister\Contract\ObjectTaskReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\FacetWeekNumberingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\BulkRowRefusalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DependentValueCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ContactMatchCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleFinalStatesInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleTransitionInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Service\Object\FacetWeekNumbering;
use OCA\OpenRegister\Service\Calendar\ObjectCalendarFeedService;
use OCA\OpenRegister\Kernel\Contracts\Core\ApprovalPositionFormCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleActionsInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RunnableActionsInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionList;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessingReadsInterface;
use OCA\OpenRegister\Listener\DependentValueListener;
use OCA\OpenRegister\Service\Dmn\DecisionTableBulkGuard;
use OCA\OpenRegister\Service\Task\ObjectTaskReader;
use OCA\OpenRegister\Service\ContactMatchingService;
use OCA\OpenRegister\Kernel\Contracts\Integrations\TaskGaugeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\RecentLensInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SaveBoundaryInterface;
use OCA\OpenRegister\Service\Interaction\ReadHistoryService;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteElevationInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionWriteElevation;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ElevationAttributionInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationAttribution;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectDateEventsSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaFormDependentsInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowNamingDocumentsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaRenameWarningsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TaskRowSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OverdueTaskSourceInterface;
use OCA\OpenRegister\Service\Task\OverdueOpenTasks;
use OCA\OpenRegister\Service\AutomationRecordWriter;
use OCA\OpenRegister\Service\Form\FormDependentsCheck;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BuiltInToolProvidersInterface;
use OCA\OpenRegister\Mcp\BuiltIn\FlowBuiltInToolProviders;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionRunner;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransientInputs;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNode;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNode;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNode;
use OCA\OpenRegister\Service\Flow\Nodes\SurveyInviteNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\TagObjectNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNodeInterface;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalKinds;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalKindsInterface;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecompute;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use OCA\OpenRegister\Service\Flow\Timer\TermDiagnostic;
use OCA\OpenRegister\Service\Flow\Timer\TermDiagnosticInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinitionsInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendars;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleFinalStateResolver;
use OCA\OpenRegister\Service\Party\PartyIndicatorGuard;
use OCA\OpenRegister\Service\Party\PartySearchInterface;
use OCA\OpenRegister\Service\Party\PartySearchService;
use OCA\OpenRegister\Service\Rules\ExpressionDefaults;
use OCA\OpenRegister\Service\SequenceService;
use OCA\OpenRegister\Service\SequenceServiceInterface;
use OCA\OpenRegister\Service\Task\ApprovalPositionFormGuard;
use OCA\OpenRegister\Service\Task\TaskCalendarDocument;
use OCA\OpenRegister\Service\Task\TaskCalendarDocumentInterface;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskMetricsProvider;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectQuotaInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UnreadCountsInterface;
use OCA\OpenRegister\Service\Interaction\UnreadCountCalculator;
use OCA\OpenRegister\Service\Quota\ObjectQuotaService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * The wiring behind FlowRegistrar.
 *
 * FlowRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the flow run guards, the shared run context, the loop step dispatcher,
 * the lifecycle's answer to property-level access, the store of the flows
 * compiled from application schedules, the object date events the platform
 * calendar reads, the party indicators' answer to file publishing, the
 * lifecycle's request state and the task services that are built by hand.
 * compiled from application schedules, the party indicators' answer to file
 * publishing, the lifecycle's request state, the task services that are
 * built by hand and the flow link service.
 *
 * Application::register() calls register() once.
 */
final class FlowWiring {

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * These are the Processes area's own interfaces: an area binds its own
	 * classes, so no lower area's map names them.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		CurrentFlowRunInterface::class => FlowRunContext::class,
		ScheduleFlowStoreInterface::class => ScheduleFlowStore::class,
		ScheduleRefusalReportInterface::class => ScheduleRefusals::class,
		\OCA\OpenRegister\Kernel\Contracts\Processes\ScheduleRefusalsInterface::class => ScheduleRefusals::class,
		SequenceServiceInterface::class => SequenceService::class,
		NodeRightsMapInterface::class => FlowNodeRightsGuard::class,
		ProcessingReadsInterface::class => ReadHistoryService::class,
		TaskGaugeInterface::class => TaskMetricsProvider::class,
		LifecycleFinalStatesInterface::class => LifecycleFinalStateResolver::class,
		ReadHistoryInterface::class       => ReadHistoryService::class,
		RecentLensInterface::class        => ReadHistoryService::class,
		TransitionInFlightInterface::class => LifecycleActionContext::class,
		WriteElevationInterface::class    => ObjectActionWriteElevation::class,
		ObjectDateEventsSourceInterface::class => ObjectCalendarFeedService::class,
		TaskRowSourceInterface::class => TaskInboxService::class,
		OverdueTaskSourceInterface::class => OverdueOpenTasks::class,
		NotificationRunRecorderInterface::class => AutomationRecordWriter::class,
		SchemaRenameWarningsInterface::class => FlowTriggerRenameCheck::class,
		FlowNamingDocumentsInterface::class => FlowNamingDocuments::class,
		SchemaFormDependentsInterface::class => FormDependentsCheck::class,
		ApprovalPositionFormCheckInterface::class => ApprovalPositionFormGuard::class,
		BuiltInToolProvidersInterface::class => FlowBuiltInToolProviders::class,
		ExpressionEvaluatorInterface::class => CalculationEvaluator::class,
		\OCA\OpenRegister\Kernel\Contracts\Notifications\PartyRecipientsInterface::class => \OCA\OpenRegister\Service\Party\PartyRecipients::class,
		PublicationRefusalInterface::class => PartyIndicatorGuard::class,
		FlowRunSignalInterface::class => FlowRunSignalService::class,
		LockObjectNodeInterface::class => LockObjectNode::class,
		HarvestSourceNodeInterface::class => HarvestSourceNode::class,
		McpClientNodeInterface::class => McpClientNode::class,
		\OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface::class => StoredFlowWriter::class,
		TriggerWebhookNodeInterface::class => TriggerWebhookNode::class,
		CodeNodeInterface::class => CodeNode::class,
		CodeRunnerClientInterface::class => CodeRunnerClient::class,
		TagObjectNodeInterface::class => TagObjectNode::class,
		WriteFileNodeInterface::class => WriteFileNode::class,
		SurveyInviteNodeInterface::class => SurveyInviteNode::class,
		AuditTrailNodeInterface::class => AuditTrailNode::class,
		ExtendInputNodeInterface::class => ExtendInputNode::class,
		PrincipalKindsInterface::class => PrincipalKinds::class,
		CalendarRecomputeInterface::class => CalendarRecompute::class,
		FacetWeekNumberingInterface::class => FacetWeekNumbering::class,
		TermDiagnosticInterface::class => TermDiagnostic::class,
		\OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface::class => ConfigurationFlowTransfer::class,
		WorkingCalendarDefinitionsInterface::class => WorkingCalendars::class,
		TaskCalendarDocumentInterface::class => TaskCalendarDocument::class,
		PartySearchInterface::class => PartySearchService::class,
		FlowConsentSweepInterface::class => FlowConsentParking::class,
		LifecycleTransitionInterface::class => TransitionEngine::class,
		LifecycleOffEdgeMoveInterface::class => \OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMove::class,
		LifecycleOffEdgeMarksInterface::class => LifecycleOffEdgeMarks::class,
		LifecycleTransientInputsInterface::class => LifecycleTransientInputs::class,
		LifecycleActionsInterface::class => TransitionEngine::class,
		\OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface::class => TransitionEngine::class,
		ExpressionDefaultsInterface::class => ExpressionDefaults::class,
		RunnableActionsInterface::class => ObjectActionList::class,
		BulkRowRefusalsInterface::class => DecisionTableBulkGuard::class,
		DependentValueCheckInterface::class => DependentValueListener::class,
		ContactMatchCacheInterface::class => ContactMatchingService::class,
		ObjectQuotaInterface::class => ObjectQuotaService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\PartyParentInterface::class => \OCA\OpenRegister\Service\Party\PartyParent::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface::class => \OCA\OpenRegister\Service\Lifecycle\LifecycleStatesKeeper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesQueryInterface::class => \OCA\OpenRegister\Service\Lifecycle\LifecycleStatesKeeper::class,
		UnreadCountsInterface::class => UnreadCountCalculator::class,
		SaveBoundaryInterface::class => AutoTransitionPass::class,
		ElevationAttributionInterface::class => ObjectActionElevationAttribution::class,
		\OCA\OpenRegister\Kernel\Contracts\BusinessTimeInterface::class => \OCA\OpenRegister\Service\Flow\Timer\BusinessTime::class,
		\OCA\OpenRegister\Kernel\Contracts\SaveWarningsInterface::class => \OCA\OpenRegister\Service\Rules\SaveWarnings::class,
		\OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNodeInterface::class => \OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarNode::class,
		// The published read of the tasks on an object (lib/Contract), for consuming apps.
		ObjectTaskReaderInterface::class => ObjectTaskReader::class,
	];

	/**
	 * Register the flow run guards, the run context, the step dispatcher, the field rules source, the bindings and the flow tasks search provider.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		(new FlowRunWiring())->register(context: $context);
		self::registerFieldRulesSource(context: $context);
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);

		self::registerLifecycleState(context: $context);
		(new FlowTaskWiring())->register(context: $context);
	}//end register()

	/**
	 * Answer property-level access's field rules port with the lifecycle state resolver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function registerFieldRulesSource(IRegistrationContext $context): void {
		(new DirectServiceAliases())->alias(context: $context, alias: FieldRulesSourceInterface::class, target: StateFieldRuleResolver::class);
	}//end registerFieldRulesSource()

	/**
	 * Register the lifecycle's request state: the named-transition context and the automatic-transition pass.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerLifecycleState(IRegistrationContext $context): void {
		// The named-transition context MUST be shared, like every piece of
		// request state: TransitionEngine declares the action on one instance and the
		// lifecycle listeners read it on another. Unshared, every named call
		// would silently fall back to matching by from/to value.
		$context->registerService(
			LifecycleActionContext::class,
			function () {
				return new LifecycleActionContext();
			}
		);

		// The automatic-transition pass MUST be shared, and for a sharper
		// reason: it IS the request's state. The listener records
		// into it, ObjectService and TransitionEngine open and close boundaries
		// on it, and the drain reads the lineage the boundary counted. Auto-
		// wired fresh at each injection point, every one of those would hold its
		// own counter: nothing would ever reach depth zero with a record in it,
		// so no automatic transition would ever fire, silently and with no
		// error anywhere.
		$context->registerService(AutoTransitionPass::class, self::buildAutoTransitionPass(...));
	}//end registerLifecycleState()

	/**
	 * Build the AutoTransitionPass service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return AutoTransitionPass
	 */
	private static function buildAutoTransitionPass(ContainerInterface $container): AutoTransitionPass {
			return new AutoTransitionPass(
				runner: $container->get(AutoTransitionRunner::class),
				logger: $container->get(LoggerInterface::class)
			);
	}//end buildAutoTransitionPass()
}//end class
