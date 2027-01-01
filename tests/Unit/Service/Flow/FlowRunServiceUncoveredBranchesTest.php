<?php

/**
 * FlowRunService: the branches the other FlowRunService suites leave unwalked —
 * a form-declared node vocabulary, an unknown node type, a node's step report,
 * the container-built acting-identity scope, a lost pin on an in-request
 * advance, a walk whose claims cannot be released and state writes that copy
 * a held secret.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Db\FlowStreamMapper;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowPlaceClaims;
use OCA\OpenRegister\Service\Flow\FlowRunAsScope;
use OCA\OpenRegister\Service\Flow\FlowRunCommit;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunStreamStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\FlowStateHandle;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowStreamAdvance;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/** A node that declares its vocabulary through a config FORM, not configKeys(). */
class FormDeclaredNode implements IFlowNode, IFlowNodeConfigForm {
	/** @var array<string,mixed> The config the node last ran with. */
	public array $lastConfig = [];

	public function getId(): string {
		return 'test.form';
	}

	public function getDisplayName(): string {
		return 'Form';
	}

	public function getDescription(): string {
		return 'Declares a form.';
	}

	public function getIcon(): string {
		return 'i.svg';
	}

	public function isAvailableForScope(int $scope): bool {
		return true;
	}

	public function validateConfig(array $config): void {
	}

	public function configForm(): array {
		return [['key' => 'subject', 'type' => 'text'], (object)['key' => 'body', 'type' => 'text']];
	}

	public function execute(FlowNodeCall $call): array {
		$this->lastConfig = $call->config;

		return $call->items;
	}
}

/** A node that writes a detail and a line into its step report. */
class ReportingNode implements IFlowNode {
	public function getId(): string {
		return 'test.report';
	}

	public function getDisplayName(): string {
		return 'Report';
	}

	public function getDescription(): string {
		return 'Reports.';
	}

	public function getIcon(): string {
		return 'i.svg';
	}

	public function isAvailableForScope(int $scope): bool {
		return true;
	}

	public function validateConfig(array $config): void {
	}

	public function execute(FlowNodeCall $call): array {
		$report = $call->context[FlowStepReport::CONTEXT_KEY];
		$report->put('looked', 'up');

		return $call->items;
	}
}

/**
 * The uncovered FlowRunService branches.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunService::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\ImplementationForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\DelegatedRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCredentialIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionPin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPassOwnerToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepCondition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepConditionReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDelegationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngine::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowEngineServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopRouting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAttempts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeInvoker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeTaxonomyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishedGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuardClock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMarkingStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunVersionPin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunWalkServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateHandle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamAdvance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSubjectItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTokenRouter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegistryStepDispatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RunAttributionQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\StepDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\SecretCopies::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPlaceClaims::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunEnding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamVisits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamWalk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamWalkLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamWalkParts::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowDirectNodeCall::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowExitChooser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowExitPlaces::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopDispatch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowLastRunRecorder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallOutcome::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallerConfig::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeIcon::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeResumeScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRunner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowPaletteEntry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowQueuedRow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunConsentGate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDebugItems::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunEvents::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGraph::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuardFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunKit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueuer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunResultWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRowWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStamp::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStartBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStartParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowSingleWalker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowStoredContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamPassWalker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamWalkFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowTransitionChoice::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkAttempt::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkParts::class)]
class FlowRunServiceUncoveredBranchesTest extends TestCase {
	use PublishedVersionDouble;

	private FlowRunMapper&MockObject $mapper;

	private LoggerInterface&MockObject $logger;

	private FormDeclaredNode $form;

	/** @var IFlowNode A node whose class lives outside the app namespace, so the dispatcher scopes it. */
	private IFlowNode $contributed;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper = $this->createMock(FlowRunMapper::class);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->method('update')->willReturnArgument(0);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->form = new FormDeclaredNode();
		$this->contributed = new class extends \ArrayObject implements IFlowNode {
			public int $calls = 0;

			public function getId(): string {
				return 'vendor.contributed';
			}

			public function getDisplayName(): string {
				return 'Contributed';
			}

			public function getDescription(): string {
				return 'From another app.';
			}

			public function getIcon(): string {
				return 'i.svg';
			}

			public function isAvailableForScope(int $scope): bool {
				return true;
			}

			public function validateConfig(array $config): void {
			}

			public function execute(FlowNodeCall $call): array {
				$this->calls++;

				return $call->items;
			}
		};
	}//end setUp()

	/**
	 * A service running nodes for real, its container answering the pin plus `$extra`.
	 *
	 * @param array<string, object> $extra Further container entries.
	 *
	 * @return FlowRunService The service.
	 */
	private function nodeService(array $extra = []): FlowRunService {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				if ($event instanceof RegisterFlowNodesEvent) {
					$event->registerNode($this->form);
					$event->registerNode(new ReportingNode());
					$event->registerNode($this->contributed);
				}
			}
		);

		$registry = new FlowNodeRegistry($dispatcher, $this->createMock(LoggerInterface::class));
		$engine   = new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class));

		$entries = $extra + [
			\OCA\OpenRegister\Db\FlowVersionMapperInterface::class => $this->publishedVersionMapper(),
			\OCA\OpenRegister\Service\Flow\FlowDefinitionPin::class => $this->pinReturning(
				graph: [
					'nodes' => [
						['id' => 'form', 'type' => 'test.form', 'config' => ['subject' => 'authored']],
						['id' => 'ghost', 'type' => 'test.unregistered'],
						['id' => 'report', 'type' => 'test.report'],
						['id' => 'contributed', 'type' => 'vendor.contributed'],
					],
					'edges' => [],
				]
			),
		];

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($entries): object {
				if (isset($entries[$id]) === true) {
					return $entries[$id];
				}

				throw new RuntimeException('not available');
			}
		);

		return new FlowRunService(
			stores: new FlowRunStores(mapper: $this->mapper, stateMapper: $this->createMock(FlowStateMapper::class)),
			walk: new FlowRunWalkServices(engine: $engine, registry: $registry),
			logger: $this->logger,
			container: $container
		);
	}//end nodeService()

	/**
	 * Queue and run one node directly.
	 *
	 * @param FlowRunService       $service The service.
	 * @param string               $nodeId  The node id.
	 * @param array<string, mixed> $config  The caller's config.
	 *
	 * @return FlowRun The run after the hop.
	 */
	private function runOne(FlowRunService $service, string $nodeId, array $config = []): FlowRun {
		$run = $service->queueRun(flowId: 'f1', options: new FlowRunQueueOptions(trigger: FlowRunService::TRIGGER_DIRECT_NODE, context: [FlowRunService::NODE_ID_CONTEXT_KEY => $nodeId], user: 'alice'));

		return $service->runNode(pass: new FlowRunPass(run: $run, flow: ['id' => 'f1', 'nodes' => [], 'edges' => []], subject: new stdClass()), config: $config);
	}//end runOne()

	public function testANodeDeclaringAConfigFormTakesOnlyItsFormKeysFromTheCaller(): void {
		$run = $this->runOne(service: $this->nodeService(), nodeId: 'form', config: ['subject' => 'picked', 'body' => 'text', 'webhookUrl' => 'x']);

		$this->assertSame(FlowRun::STATUS_COMPLETED, $run->getStatus());
		$this->assertSame(['subject' => 'picked', 'body' => 'text'], $this->form->lastConfig);
	}//end testANodeDeclaringAConfigFormTakesOnlyItsFormKeysFromTheCaller()

	public function testAnUnknownNodeTypeTakesNothingFromTheCallerAndFailsTheRun(): void {
		$run = $this->runOne(service: $this->nodeService(), nodeId: 'ghost', config: ['anything' => 'x']);

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertStringContainsString('test.unregistered', (string)$run->getError());
	}//end testAnUnknownNodeTypeTakesNothingFromTheCallerAndFailsTheRun()

	public function testWhatANodeReportsLandsOnItsCompletedLogEntry(): void {
		$run = $this->runOne(service: $this->nodeService(), nodeId: 'report');

		$log   = (array)$run->getLog();
		$entry = end($log);
		$this->assertSame(FlowRun::STATUS_COMPLETED, $run->getStatus());
		$this->assertSame(['looked' => 'up'], $entry['report'] ?? null);
	}//end testWhatANodeReportsLandsOnItsCompletedLogEntry()

	public function testAContributedNodeRunsInsideTheContainerBuiltIdentityScope(): void {
		$scope = $this->createMock(FlowRunAsScope::class);
		$scope->expects($this->once())->method('call')->willReturnCallback(
			static fn (array $context, callable $operation): mixed => $operation()
		);

		$run = $this->runOne(service: $this->nodeService(extra: [FlowRunAsScope::class => $scope]), nodeId: 'contributed');

		$this->assertSame(FlowRun::STATUS_COMPLETED, $run->getStatus());
		$this->assertSame(1, $this->contributed->calls);
	}//end testAContributedNodeRunsInsideTheContainerBuiltIdentityScope()

	public function testAnAdvanceOnARunWhosePinnedVersionIsGoneFailsTheRun(): void {
		$engine = $this->createMock(FlowEngine::class);
		$engine->expects($this->never())->method('run');

		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('f1');
		$run->setFlowVersion(7);
		$run->setStatus(FlowRun::STATUS_SUSPENDED);

		$after = $this->streamService(engine: $engine, commit: $this->createMock(FlowRunCommit::class))
			->advanceBranch(pass: new FlowRunPass(run: $run, flow: ['id' => 'f1'], subject: new stdClass()), advance: new FlowStreamAdvance(streamId: 's1', budget: 'all'));

		$this->assertSame(FlowRun::STATUS_FAILED, $after->getStatus());
		$this->assertSame(
			'Version 7 of flow "f1" could not be resolved, so this run cannot continue. It has NOT been moved to another version.',
			$after->getError()
		);
	}//end testAnAdvanceOnARunWhosePinnedVersionIsGoneFailsTheRun()

	public function testAWalkWhoseClaimsCannotBeReleasedIsStillFailedAndTheReleaseIsLogged(): void {
		$engine = $this->createMock(FlowEngine::class);
		$engine->method('run')->willThrowException(new RuntimeException('engine broke'));
		$commit = $this->createMock(FlowRunCommit::class);
		$commit->expects($this->once())->method('end')->willThrowException(new RuntimeException('claims locked'));

		$this->logger->expects($this->atLeastOnce())->method('warning')->willReturnCallback(
			function (string $message, array $context = []) use (&$seen): void {
				$seen[] = [$message, $context['error'] ?? null];
			}
		);
		$seen = [];

		$after = $this->streamService(engine: $engine, commit: $commit)
			->executePass(pass: new FlowRunPass(run: $this->queuedRun(), flow: ['id' => 'f1'], subject: new stdClass()), origin: new FlowRunOrigin(items: [], startAt: null));

		$this->assertSame(FlowRun::STATUS_FAILED, $after->getStatus());
		$this->assertContains(['[FlowRunService] Could not release a failed walk\'s claims; the reaper will', 'claims locked'], $seen);
	}//end testAWalkWhoseClaimsCannotBeReleasedIsStillFailedAndTheReleaseIsLogged()

	public function testAStateValueThisRunWroteThatCopiesAHeldSecretIsRedacted(): void {
		$ref    = (new ObjectActionSecrets())->hold(values: ['apiKey' => 'sk-very-secret']);
		$handle = new FlowStateHandle(['cursor' => 'sk-very-secret']);
		$handle->set(key: 'token', value: 'sk-very-secret');
		$handle->set(key: 'note', value: 'harmless');

		$engine = $this->createMock(FlowEngine::class);
		$engine->method('run')->willReturn(
			[
				'status' => FlowEngine::STATUS_COMPLETED,
				'log' => [],
				'items' => [],
				'context' => [FlowStateHandle::CONTEXT_KEY => $handle, ObjectActionSecrets::CONTEXT_KEY => $ref],
			]
		);

		try {
			$after = $this->streamService(engine: $engine, commit: null)
				->executePass(pass: new FlowRunPass(run: $this->queuedRun(), flow: ['id' => 'f1'], subject: new stdClass()), origin: new FlowRunOrigin(items: [], startAt: null));
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame(FlowRun::STATUS_COMPLETED, $after->getStatus());
		$this->assertSame(ObjectActionSecrets::REDACTED, $handle->get(key: 'token'));
		$this->assertSame('harmless', $handle->get(key: 'note'));
		// Loaded, not written by this run: it stands as it was.
		$this->assertSame('sk-very-secret', $handle->get(key: 'cursor'));
	}//end testAStateValueThisRunWroteThatCopiesAHeldSecretIsRedacted()

	/**
	 * A queued, unpinned run.
	 *
	 * @return FlowRun The run.
	 */
	private function queuedRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('f1');
		$run->setStatus(FlowRun::STATUS_QUEUED);
		$run->setItems([]);

		return $run;
	}//end queuedRun()

	/**
	 * A service on a mocked engine, with the stream layer when a commit is given.
	 *
	 * @param FlowEngine         $engine The engine.
	 * @param FlowRunCommit|null $commit The commit, or null for no stream layer.
	 *
	 * @return FlowRunService The service.
	 */
	private function streamService(FlowEngine $engine, ?FlowRunCommit $commit): FlowRunService {
		$versions  = $this->publishedVersionMapper();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($versions): object {
				if ($id === \OCA\OpenRegister\Db\FlowVersionMapperInterface::class) {
					return $versions;
				}

				throw new RuntimeException('not available');
			}
		);

		$streams = null;
		if ($commit !== null) {
			$streams = new FlowRunStreamStores(streamMapper: $this->createMock(FlowStreamMapper::class), claims: $this->createMock(FlowPlaceClaims::class), commit: $commit);
		}

		$stores = $streams === null
			? new FlowRunStores(mapper: $this->mapper, stateMapper: $this->createMock(FlowStateMapper::class))
			: new FlowRunStores(mapper: $this->mapper, stateMapper: $this->createMock(FlowStateMapper::class), streams: $streams);

		return new FlowRunService(
			stores: $stores,
			walk: new FlowRunWalkServices(engine: $engine, registry: $this->createMock(FlowNodeRegistry::class)),
			logger: $this->logger,
			container: $container
		);
	}//end streamService()
}//end class
