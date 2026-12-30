<?php

/**
 * The read endpoints backing the visual flow builder.
 *
 * `eventCatalog()` answers "what can start a flow"; `nodeCatalog()` answers
 * "what can a flow do". The second had no HTTP surface at all, so anything
 * building a flow UI had to hardcode the step list — which goes stale silently
 * the moment an app contributes a leaf, because an unknown `edges[].type` only
 * fails when the flow RUNS.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowControllerFactory;
use OCA\OpenRegister\Controller\FlowController;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The uses-list below is load-bearing, not decoration. phpunit.xml sets
 * `beStrictAboutCoverageMetadata`, so a covers-tagged test that executes an
 * unlisted class is RISKY and PHPUnit discards its coverage entirely — this
 * class's whole coverage was being thrown away over the real FlowAccess it
 * deliberately constructs, and the CI coverage guard read that as the
 * controller being untested.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FlowController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeTypes::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdoptionRefused::class)]
#[UsesClass(\OCA\OpenRegister\Exception\BpmnSchemaInvalid::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnImporter::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowRunRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnDiagramLayout::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnMappingReport::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportDiagram::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportElements::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportGraphBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnImportPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnInterchange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\Exception\BpmnImportRefused::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodePreflight::class)]
class FlowControllerTest extends TestCase {

	/**
	 * The mocked request.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * The mocked node registry.
	 *
	 * @var FlowNodeRegistry
	 */
	private FlowNodeRegistry $nodes;

	/**
	 * The mocked preflight.
	 *
	 * @var FlowNodePreflight
	 */
	private FlowNodePreflight $preflight;

	/**
	 * The mocked trigger catalog.
	 *
	 * @var EventCatalogService
	 */
	private EventCatalogService $eventCatalog;

	/**
	 * The flow CRUD surface, mocked.
	 *
	 * @var \OCA\OpenRegister\Service\Flow\FlowService
	 */
	private $flows;

	/**
	 * The action-rights matrix, mocked to allow by default.
	 *
	 * Declared rather than assigned dynamically: PHP 8.2 deprecates dynamic
	 * properties, and this one was created on the fly in setUp().
	 *
	 * @var \OCA\OpenRegister\Service\OpenRegisterActionAuthService
	 */
	private $actionAuth;

	/**
	 * The mocked user session, used to resolve the caller.
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * The mocked group manager, used to answer "is the caller an admin".
	 *
	 * @var IGroupManager
	 */
	private IGroupManager $groupManager;

	/**
	 * The controller under test.
	 *
	 * @var FlowController
	 */
	private FlowController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->nodes = $this->createMock(FlowNodeRegistry::class);
		$this->preflight = $this->createMock(FlowNodePreflight::class);
		$this->eventCatalog = $this->createMock(EventCatalogService::class);

		$this->flows = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowService::class);

		$this->actionAuth = $this->createMock(\OCA\OpenRegister\Service\OpenRegisterActionAuthService::class);
		$this->actionAuth->method('can')->willReturn(true);

		// Default to an ADMIN caller so the pre-existing tests keep exercising
		// the palette they were written against; the escalation tests below
		// override this with a non-admin.
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$adminUser = $this->createMock(IUser::class);
		$adminUser->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($adminUser);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->eventCatalog,
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			// A REAL FlowAccess over the same three mocks the controller used
			// to take directly, not a mock of it. The extraction moved where
			// these live, not what they decide, and every assertion below still
			// exercises the same session / group / rights logic end to end.
			//
			// The action-auth ALLOWS by default, so the pre-existing tests keep
			// asserting what they were written to assert. The rights themselves
			// are covered in ActionAuthEveryoneTest, and the refusal path below
			// overrides this.
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

	}//end setUp()

	/**
	 * A real FlowAccess over the given collaborators.
	 *
	 * @param IUserSession $userSession The session.
	 * @param IGroupManager $groupManager The group manager.
	 * @param \OCA\OpenRegister\Service\OpenRegisterActionAuthService $actionAuth The rights matrix.
	 *
	 * @return FlowAccess The access service.
	 */
	private function access(
		IUserSession $userSession,
		IGroupManager $groupManager,
		\OCA\OpenRegister\Service\OpenRegisterActionAuthService $actionAuth,
	): FlowAccess {
		return new FlowAccess(
			userSession: $userSession,
			groupManager: $groupManager,
			actionAuth: $actionAuth
		);

	}//end access()

	/**
	 * The catalog surfaces the registry's palette in the documented envelope.
	 *
	 * @return void
	 */
	public function testNodeCatalogReturnsThePaletteWithATotal(): void {
		$palette = [
			['id' => 'openregister.set-fields', 'displayName' => 'Edit fields', 'description' => '', 'icon' => '/i.svg'],
			['id' => 'openconnector.source-call', 'displayName' => 'Call a source', 'description' => '', 'icon' => '/j.svg'],
		];
		$this->nodes->method('palette')->willReturn($palette);

		$response = $this->controller->nodeCatalog();
		$data = $response->getData();

		// Each entry gains `requiresRight` (null: neither step needs a right) and no `locked`.
		$expected = array_map(static fn (array $entry): array => $entry + ['requiresRight' => null], $palette);
		$this->assertSame($expected, $data['results']);
		$this->assertSame(2, $data['total'], 'the envelope matches eventCatalog()');

	}//end testNodeCatalogReturnsThePaletteWithATotal()

	/**
	 * An app-contributed leaf is visible — the whole point of the endpoint.
	 *
	 * @return void
	 */
	public function testNodeCatalogSurfacesAppContributedLeaves(): void {
		$this->nodes->method('palette')->willReturn(
			[['id' => 'hermiq.agent-step', 'displayName' => 'Agent step', 'description' => '', 'icon' => '']]
		);

		$ids = array_column($this->controller->nodeCatalog()->getData()['results'], 'id');

		$this->assertContains('hermiq.agent-step', $ids);

	}//end testNodeCatalogSurfacesAppContributedLeaves()

	/**
	 * An ADMIN caller gets the admin palette without asking for it.
	 *
	 * The name says "defaults" because that is what it means for an
	 * administrator. It is no longer a property of the request: the scope is
	 * derived from the caller, and this test's caller is an admin because
	 * setUp() makes one. The non-admin half is covered at the bottom of this
	 * class.
	 *
	 * @return void
	 */
	public function testNodeCatalogDefaultsToAdminScope(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->nodes->expects($this->once())
			->method('palette')
			->with(IManager::SCOPE_ADMIN)
			->willReturn([]);

		$this->controller->nodeCatalog();

	}//end testNodeCatalogDefaultsToAdminScope()

	/**
	 * `?scope=user` filters to what a non-administrator may actually run —
	 * offering an admin-only step to a user would produce a flow that only
	 * fails once it runs.
	 *
	 * @return void
	 */
	public function testNodeCatalogHonoursTheUserScope(): void {
		$this->request->method('getParam')->willReturn('user');
		$this->nodes->expects($this->once())
			->method('palette')
			->with(IManager::SCOPE_USER)
			->willReturn([]);

		$this->controller->nodeCatalog();

	}//end testNodeCatalogHonoursTheUserScope()

	/**
	 * An empty registry is a legal answer, not an error.
	 *
	 * @return void
	 */
	public function testNodeCatalogHandlesAnEmptyRegistry(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->nodes->method('palette')->willReturn([]);

		$data = $this->controller->nodeCatalog()->getData();

		$this->assertSame([], $data['results']);
		$this->assertSame(0, $data['total']);

	}//end testNodeCatalogHandlesAnEmptyRegistry()

	/**
	 * `?list=slots` serves the slot table as rows a manifest table can render.
	 *
	 * The state's natural shape and a table's required shape genuinely differ:
	 * a slot table is keyed by slot number so a claim is one lookup, while a
	 * manifest `object-table` needs an array at its responsePath.
	 *
	 * @return void
	 */
	public function testStateCanServeOneKeyAsAList(): void {
		$state = new \OCA\OpenRegister\Db\FlowState();
		$state->setFlowId('flow-1');
		$state->setState(
			[
				'slots' => [
					'1' => ['holder' => 'issue-7', 'since' => '2026-07-31T10:00:00+00:00', 'stage' => 'builder'],
					'2' => null,
				],
			]
		);

		$mapper = $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class);
		$mapper->method('findByFlow')->willReturn($state);

		$this->request->method('getParam')->willReturn('slots');

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$mapper,
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$data = $controller->state(flowId: 'flow-1')->getData();

		$this->assertSame('slots', $data['key']);
		$this->assertSame(2, $data['total']);
		$this->assertSame('issue-7', $data['results'][0]['holder']);
		$this->assertSame('builder', $data['results'][0]['stage']);

		// A FREE slot is a row, not an omission. A table that drops empty slots
		// reads as a smaller pool rather than an idle one.
		$this->assertSame(2, $data['results'][1]['slot']);
		$this->assertArrayNotHasKey('holder', $data['results'][1]);

	}//end testStateCanServeOneKeyAsAList()

	/**
	 * THE SECURITY PROPERTY for `state()`.
	 *
	 * `GET /api/flow/{flowId}/state` is `@NoAdminRequired`, and it used to hand
	 * the client-supplied uuid straight to `FlowStateMapper::findByFlow()`,
	 * which applies no organisation scoping whatsoever. Any authenticated user
	 * could therefore read any other organisation's flow state — arbitrary data
	 * written by flow nodes (slot holders, external ids, run bookkeeping) — by
	 * naming its uuid. It was also the only method in the class that broke the
	 * invariant its own file header states.
	 *
	 * Two assertions, because either alone is satisfiable without the fix:
	 * the mapper must not be consulted at all, AND the caller must get a 404
	 * rather than an empty-but-200 body that reads like "this flow has no
	 * state".
	 *
	 * @return void
	 */
	public function testStateRefusesAFlowTheCallerMayNotSee(): void {
		$mapper = $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class);
		$mapper->expects($this->never())->method('findByFlow');

		$this->flows->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('No such flow'));

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$mapper,
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$response = $controller->state(flowId: 'someone-elses-flow');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'No such flow'], $response->getData());

	}//end testStateRefusesAFlowTheCallerMayNotSee()

	/**
	 * The positive control for the test above: a flow the caller CAN see still
	 * serves its state. A refusal test that cannot be shown to pass on the
	 * allowed path is only evidence about the refusal.
	 *
	 * @return void
	 */
	public function testStateStillServesAFlowTheCallerCanSee(): void {
		$state = new \OCA\OpenRegister\Db\FlowState();
		$state->setFlowId('flow-1');
		$state->setState(['slots' => ['1' => ['holder' => 'issue-7']]]);

		$mapper = $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class);
		$mapper->expects($this->once())->method('findByFlow')->willReturn($state);

		$this->flows->method('find')->willReturn(new \OCA\OpenRegister\Db\Flow());
		$this->request->method('getParam')->willReturn('');

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$mapper,
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$response = $controller->state(flowId: 'flow-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['1' => ['holder' => 'issue-7']], $response->getData()['state']['slots']);

	}//end testStateStillServesAFlowTheCallerCanSee()

	/**
	 * The version preflight answers what publishing would be called.
	 *
	 * A GET that changes nothing: the author is asking before they commit to
	 * an answer, so it neither requires a `bump` nor refuses one.
	 *
	 * @return void
	 */
	public function testTheVersionPreviewAnswersWhatPublishingWouldDo(): void {
		$flow = new \OCA\OpenRegister\Db\Flow();
		$flow->setUuid('flow-1');
		$this->flows->method('find')->willReturn($flow);
		$this->request->method('getParam')->willReturn('');

		$versionService = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class);
		$versionService->expects($this->once())
			->method('previewPublish')
			->willReturn(
				[
					'verdict'      => 'major',
					'next'         => '2.0.0',
					'removed'      => 'This removes steps middle.',
					'removedNodes' => ['middle'],
					'removedEdges' => ['start->middle'],
					'removedKeys'  => [],
					'first'        => false,
					'current'      => '1.4.0',
				]
			);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$versionService
		);

		$response = $controller->versionPreview(id: 'flow-1');

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('major', $data['verdict']);
		$this->assertSame('2.0.0', $data['next']);
		// NAMED, not merely counted. "This publish is major" without saying
		// what went is the version an author learns to ignore.
		$this->assertSame(['middle'], $data['removedNodes']);

	}//end testTheVersionPreviewAnswersWhatPublishingWouldDo()

	/**
	 * A preflight for a flow the caller cannot see is a 404, like every other
	 * read of it.
	 *
	 * @return void
	 */
	public function testTheVersionPreviewRefusesAFlowTheCallerCannotSee(): void {
		$this->flows->method('find')->willThrowException(
			new \OCP\AppFramework\Db\DoesNotExistException('no such flow')
		);
		$this->request->method('getParam')->willReturn('');

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$this->assertSame(404, $controller->versionPreview(id: 'someone-elses-flow')->getStatus());

	}//end testTheVersionPreviewRefusesAFlowTheCallerCannotSee()

	/**
	 * Without `?list=`, the payload is unchanged — no `results`, no `total`.
	 *
	 * @return void
	 */
	public function testStateWithoutListIsUnchanged(): void {
		$mapper = $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class);
		$mapper->method('findByFlow')->willReturn(null);

		$this->request->method('getParam')->willReturn('');

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$mapper,
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$data = $controller->state(flowId: 'flow-1')->getData();

		$this->assertSame([], $data['state']);
		$this->assertArrayNotHasKey('results', $data);

	}//end testStateWithoutListIsUnchanged()

	/**
	 * Preflighting a document that cannot run answers 200 with a verdict.
	 *
	 * A flow that will not run is a valid ANSWER, not a failed request — a CI
	 * job asking the question needs the finding list, not an HTTP error it has
	 * to reverse-engineer.
	 *
	 * @return void
	 */
	public function testValidateReportsBlockingFindings(): void {
		$flow = [
			'name' => 'hydra-file-findings',
			'nodes' => [['id' => 'a'], ['id' => 'b']],
			'edges' => [['id' => 'e1', 'from' => 'a', 'to' => 'b', 'type' => 'openregister.explode']],
		];

		$this->request->method('getParam')->willReturn($flow);
		$this->preflight->method('looksLikeFlow')->willReturn(true);
		$this->preflight->method('inspect')->willReturn(
			[
				'blocking' => [
					[
						'type' => 'openregister.explode',
						'app' => 'openregister',
						'edge' => 'e1',
						'reason' => FlowNodePreflight::REASON_MISSING_FROM_OWNER,
					],
				],
				'warnings' => [],
			]
		);
		$this->preflight->method('describe')->willReturn('Flow "hydra-file-findings" names 1 step type(s)');

		$response = $this->controller->validate();

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertFalse($data['valid']);
		$this->assertCount(1, $data['blocking']);
		$this->assertSame('openregister.explode', $data['blocking'][0]['type']);
		$this->assertArrayHasKey('message', $data);

	}//end testValidateReportsBlockingFindings()

	/**
	 * An absent optional app is a warning, and the document stays valid.
	 *
	 * @return void
	 */
	public function testValidateTreatsAnAbsentAppAsAWarning(): void {
		$this->request->method('getParam')->willReturn(['nodes' => [], 'edges' => []]);
		$this->preflight->method('looksLikeFlow')->willReturn(true);
		$this->preflight->method('inspect')->willReturn(
			[
				'blocking' => [],
				'warnings' => [
					[
						'type' => 'openconnector.source-call',
						'app' => 'openconnector',
						'edge' => 'e1',
						'reason' => FlowNodePreflight::REASON_OWNER_NOT_ENABLED,
					],
				],
			]
		);

		$data = $this->controller->validate()->getData();

		$this->assertTrue($data['valid']);
		$this->assertCount(1, $data['warnings']);
		$this->assertArrayNotHasKey('message', $data);

	}//end testValidateTreatsAnAbsentAppAsAWarning()

	/**
	 * A body that is not a graph is a 400, not a silent pass.
	 *
	 * @return void
	 */
	public function testValidateRejectsANonFlowBody(): void {
		$this->request->method('getParam')->willReturn(['title' => 'not a flow']);
		$this->preflight->method('looksLikeFlow')->willReturn(false);

		$response = $this->controller->validate();

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['valid']);

	}//end testValidateRejectsANonFlowBody()

	/**
	 * A body with no nodes or edges is answered 400 by the REAL preflight's graph test.
	 *
	 * The test above mocks `looksLikeFlow()`; this one runs the controller over
	 * the real FlowNodePreflight, so the 400 follows from the body itself.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md#scenario-a-body-that-is-not-a-graph-is-rejected
	 *
	 * @return void
	 */
	public function testValidateRejectsABodyWithNoNodesOrEdges(): void {
		$this->request->method('getParam')->willReturn(['name' => 'no graph', 'title' => 'not a flow']);
		$preflight  = new FlowNodePreflight(
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowNodeCatalogueInterface::class),
			$this->createMock(\OCP\App\IAppManager::class),
			$this->createMock(\Psr\Log\LoggerInterface::class)
		);
		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->eventCatalog,
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$response = $controller->validate();

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['valid']);
		$this->assertStringContainsString('does not describe a flow graph', $response->getData()['message']);

	}//end testValidateRejectsABodyWithNoNodesOrEdges()

	/**
	 * A non-administrator must never receive the admin palette.
	 *
	 * This is the regression test for the actual defect. The scope used to come
	 * from `?scope=`, which is the caller's to set, so it could never have been
	 * a privilege check — and because it DEFAULTED to SCOPE_ADMIN, the failure
	 * mode was the dangerous one: a non-administrator who simply did not send
	 * the parameter got the admin palette. Omitting it is the normal case.
	 *
	 * @return void
	 */
	public function testANonAdminNeverReceivesTheAdminPaletteWhenNoScopeIsSent(): void {
		$userSession = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$plainUser = $this->createMock(IUser::class);
		$plainUser->method('getUID')->willReturn('jan');
		$userSession->method('getUser')->willReturn($plainUser);
		$groupManager->method('isAdmin')->willReturn(false);

		// No scope parameter — the normal case, and the one that used to leak.
		$this->request->method('getParam')->willReturn(null);
		$this->nodes->expects($this->once())
			->method('palette')
			->with(IManager::SCOPE_USER)
			->willReturn([]);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($userSession, $groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$controller->nodeCatalog();

	}//end testANonAdminNeverReceivesTheAdminPaletteWhenNoScopeIsSent()

	/**
	 * A non-administrator cannot escalate by ASKING for the admin scope.
	 *
	 * @return void
	 */
	public function testANonAdminCannotRequestTheAdminScope(): void {
		$userSession = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$plainUser = $this->createMock(IUser::class);
		$plainUser->method('getUID')->willReturn('jan');
		$userSession->method('getUser')->willReturn($plainUser);
		$groupManager->method('isAdmin')->willReturn(false);

		$this->request->method('getParam')->willReturn('admin');
		$this->nodes->expects($this->once())
			->method('palette')
			->with(IManager::SCOPE_USER)
			->willReturn([]);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($userSession, $groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$controller->nodeCatalog();

	}//end testANonAdminCannotRequestTheAdminScope()

	/**
	 * An unresolvable session fails CLOSED, onto the reduced palette.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSessionGetsTheUserPalette(): void {
		$userSession = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$userSession->method('getUser')->willReturn(null);
		$groupManager->expects($this->never())->method('isAdmin');

		$this->request->method('getParam')->willReturn(null);
		$this->nodes->expects($this->once())
			->method('palette')
			->with(IManager::SCOPE_USER)
			->willReturn([]);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($userSession, $groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$controller->nodeCatalog();

	}//end testAnUnresolvableSessionGetsTheUserPalette()

	/**
	 * A caller without the right is refused with 403, not 500.
	 *
	 * The four flow rights are seeded open, so this path only fires once an
	 * admin has narrowed them — which makes it exactly the one nobody
	 * exercises by accident. It returns a RESPONSE rather than letting an OCS
	 * exception escape a plain Controller, because that surfaces as a 500, and
	 * a right that reads as a server fault is one nobody can act on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-creating-editing-and-running-a-flow-are-named-rights
	 */
	public function testAWriteIsRefusedWhenTheRightIsNotHeld(): void {
		$denying = $this->createMock(\OCA\OpenRegister\Service\OpenRegisterActionAuthService::class);
		$denying->method('can')->willReturn(false);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $denying),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		// The flow service must never be reached: a refusal that still wrote
		// would be a right in name only.
		$this->flows->expects($this->never())->method('save');
		$this->flows->expects($this->never())->method('run');

		$responses = [
			$controller->create(),
			$controller->update('x'),
			$controller->destroy('x'),
			$controller->run('x'),
		];

		foreach ($responses as $response) {
			$this->assertSame(403, $response->getStatus());
		}

	}//end testAWriteIsRefusedWhenTheRightIsNotHeld()

	/**
	 * A flow the caller may not run answers 403 with the reason, not a 500.
	 *
	 * An imported flow arrives with no owner, so "Run now" is refused with
	 * "Adopt it first". That refusal escaped the controller and the page
	 * could only say that something broke.
	 *
	 * @return void
	 */
	public function testARunRefusalAnswersWithItsReason(): void {
		$this->flows->method('run')->willThrowException(
			new \OCA\OpenRegister\Exception\FlowRunRefused(
				verdict: \OCA\OpenRegister\Service\Flow\FlowRunAuthorization::NO_OWNER,
				message: 'This flow has no owner, so it cannot run. Adopt it first.'
			)
		);

		$response = $this->controller->run('x');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('This flow has no owner, so it cannot run. Adopt it first.', $response->getData()['error']);
		$this->assertSame(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::NO_OWNER, $response->getData()['verdict']);

	}//end testARunRefusalAnswersWithItsReason()

	/**
	 * A helper that answers a fixed value for named `getParam()` keys and the
	 * request-default for anything else, mirroring the `match` pattern already
	 * used by `AuditQueryControllerTest`.
	 *
	 * @param array<string, mixed> $params The keys to answer, by name.
	 *
	 * @return void
	 */
	private function stubParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($params) {
				if (array_key_exists($key, $params) === true) {
					return $params[$key];
				}

				return $default;
			}
		);
	}//end stubParams()

	/**
	 * `?applicationSlug=` is forwarded to both `findAll()` and `count()` — the
	 * same handling `?app=` already gets.
	 *
	 * @return void
	 */
	public function testIndexForwardsTheApplicationSlugFilter(): void {
		$this->stubParams(['applicationSlug' => 'hydra']);

		$this->flows->expects($this->once())
			->method('findAll')
			->with(null, 'hydra', null, 100, 0)
			->willReturn([]);

		$this->flows->expects($this->once())
			->method('count')
			->with(null, 'hydra')
			->willReturn(0);

		$response = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
	}//end testIndexForwardsTheApplicationSlugFilter()

	/**
	 * A whitespace-only `applicationSlug` is treated as empty — `trim()` is
	 * used to test for emptiness, the same way `?app=` already is — and
	 * forwards `null` rather than the untrimmed string.
	 *
	 * @return void
	 */
	public function testIndexTreatsAWhitespaceOnlyApplicationSlugAsEmpty(): void {
		$this->stubParams(['applicationSlug' => '   ']);

		$this->flows->expects($this->once())
			->method('findAll')
			->with(null, null, null, 100, 0)
			->willReturn([]);

		$this->flows->expects($this->once())
			->method('count')
			->with(null, null)
			->willReturn(0);

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
	}//end testIndexTreatsAWhitespaceOnlyApplicationSlugAsEmpty()

	/**
	 * An absent or empty `applicationSlug` forwards `null` — unfiltered,
	 * matching current behaviour exactly as an absent `app` already does.
	 *
	 * @return void
	 */
	public function testIndexForwardsNullWhenApplicationSlugIsAbsentOrEmpty(): void {
		$this->stubParams(['applicationSlug' => '']);

		$this->flows->expects($this->once())
			->method('findAll')
			->with(null, null, null, 100, 0)
			->willReturn([]);

		$this->flows->expects($this->once())
			->method('count')
			->with(null, null)
			->willReturn(0);

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
	}//end testIndexForwardsNullWhenApplicationSlugIsAbsentOrEmpty()

	/**
	 * `?app=` and `?applicationSlug=` compose — both are forwarded on the same
	 * call, narrowing by both rather than either alone.
	 *
	 * @return void
	 */
	public function testIndexComposesTheAppAndApplicationSlugFilters(): void {
		$this->stubParams(['app' => 'hermiq', 'applicationSlug' => 'hydra']);

		$flow = new Flow();

		$this->flows->expects($this->once())
			->method('findAll')
			->with('hermiq', 'hydra', null, 100, 0)
			->willReturn([$flow]);

		$this->flows->expects($this->once())
			->method('count')
			->with('hermiq', 'hydra')
			->willReturn(1);

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(1, $response->getData()['total']);
	}//end testIndexComposesTheAppAndApplicationSlugFilters()

	/**
	 * A controller whose services carry the given run summary reader.
	 *
	 * @param \OCA\OpenRegister\Service\Flow\FlowRunSummaryReader $reader The reader.
	 *
	 * @return FlowController
	 */
	private function controllerWithRunSummary(\OCA\OpenRegister\Service\Flow\FlowRunSummaryReader $reader): FlowController {
		$args = FlowControllerFactory::args(
			'openregister',
			$this->request,
			$this->eventCatalog,
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		return new FlowController(
			$args[0],
			new \OCA\OpenRegister\Controller\Support\FlowControllerServices(
				catalogue: $args[1]->catalogue,
				definitions: $args[1]->definitions,
				runSummary: $reader
			)
		);
	}//end controllerWithRunSummary()

	/**
	 * `?runSummarySince=` adds the listed flows' run summary to the list answer,
	 * so a flow list page does not chain `GET /api/flow-runs/summary`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
	 */
	public function testIndexCarriesTheRunSummaryOfTheListedFlowsWhenAsked(): void {
		$this->stubParams(['runSummarySince' => '2026-12-07T00:00:00+01:00']);
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$this->flows->method('findAll')->willReturn([$flow]);
		$this->flows->method('count')->willReturn(1);

		$reader = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowRunSummaryReader::class);
		$reader->method('parseSince')->willReturnCallback(
			static fn (mixed $raw): \DateTime => (new \DateTime((string)$raw))->setTimezone(new \DateTimeZone('UTC'))
		);
		$reader->expects($this->once())->method('summarize')
			->with(['flow-1'], $this->isInstanceOf(\DateTime::class))
			->willReturn(['flow-1' => ['lastRun' => null, 'runsSince' => 3]]);

		$data = $this->controllerWithRunSummary($reader)->index()->getData();

		$this->assertSame(3, $data['runSummary']->{'flow-1'}['runsSince']);
		$this->assertSame('2026-12-06T23:00:00+00:00', $data['runSummarySince']);
		$this->assertSame(1, $data['total']);
	}//end testIndexCarriesTheRunSummaryOfTheListedFlowsWhenAsked()

	/**
	 * Without `runSummarySince`, or with an unreadable one, the list answer is
	 * unchanged and nothing is summarised: the client falls back to the summary read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
	 */
	public function testIndexCarriesNoRunSummaryUnlessAReadableMomentIsAsked(): void {
		$this->stubParams(['runSummarySince' => 'not a date']);
		$this->flows->method('findAll')->willReturn([new Flow()]);
		$this->flows->method('count')->willReturn(1);

		$reader = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowRunSummaryReader::class);
		$reader->method('parseSince')->willReturn(null);
		$reader->expects($this->never())->method('summarize');

		$data = $this->controllerWithRunSummary($reader)->index()->getData();

		$this->assertArrayNotHasKey('runSummary', $data);
		$this->assertArrayNotHasKey('runSummarySince', $data);
		$this->assertSame(['results', 'total', 'limit', 'offset'], array_keys($data));
	}//end testIndexCarriesNoRunSummaryUnlessAReadableMomentIsAsked()

	/**
	 * The list clamps its window to 1..200 rows from offset 0 and passes the
	 * filters through: a blank filter is absent, `enabled` is read as a boolean.
	 *
	 * @return void
	 */
	public function testIndexClampsTheWindowAndPassesTheFilters(): void {
		$this->stubParams(['limit' => 500, 'offset' => -3, 'app' => 'procest', 'applicationSlug' => '  ', 'enabled' => 'false']);
		$this->flows->expects($this->once())->method('findAll')
			->with('procest', null, false, 200, 0)
			->willReturn([]);
		$this->flows->expects($this->once())->method('count')->with('procest', null)->willReturn(7);

		$data = $this->controller->index()->getData();

		$this->assertSame(['results' => [], 'total' => 7, 'limit' => 200, 'offset' => 0], $data);
	}//end testIndexClampsTheWindowAndPassesTheFilters()

	/**
	 * A controller wired without a reader (older wiring, tests) answers the plain list.
	 *
	 * @return void
	 */
	public function testIndexWithoutAReaderAnswersThePlainList(): void {
		$this->stubParams(['runSummarySince' => '2026-12-07']);
		$this->flows->method('findAll')->willReturn([]);
		$this->flows->method('count')->willReturn(0);

		$data = $this->controller->index()->getData();

		$this->assertArrayNotHasKey('runSummary', $data);
	}//end testIndexWithoutAReaderAnswersThePlainList()

	/**
	 * The trigger catalog is served in the documented `{results,total}`
	 * envelope, straight from the catalog service.
	 *
	 * @return void
	 */
	public function testEventCatalogReturnsTheTriggerCatalogWithATotal(): void {
		$catalog = [
			['id' => 'object.created', 'label' => 'Object created', 'group' => 'objects'],
			['id' => 'object.updated', 'label' => 'Object updated', 'group' => 'objects'],
			['id' => 'schema.changed', 'label' => 'Schema changed', 'group' => 'schemas', 'legacy' => true],
		];

		$this->eventCatalog->expects($this->once())
			->method('getCatalog')
			->willReturn($catalog);

		$response = $this->controller->eventCatalog();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(3, $response->getData()['total']);
		$this->assertSame('object.created', $response->getData()['results'][0]['id']);
	}//end testEventCatalogReturnsTheTriggerCatalogWithATotal()

	/**
	 * logActions() forwards the POSTed log entry to the node registry and
	 * returns whatever the contributing node says the entry points at.
	 *
	 * @return void
	 */
	public function testLogActionsForwardsTheEntryToTheNodeRegistry(): void {
		$entry = ['type' => 'openconnector.source-call', 'callLogId' => 7];

		$this->request->method('getParam')->willReturn($entry);

		$this->nodes->expects($this->once())
			->method('logActions')
			->with($entry)
			->willReturn([['label' => 'Call log', 'href' => '/apps/openconnector/call-logs/7']]);

		$response = $this->controller->logActions();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $response->getData()['results']);
		$this->assertSame('Call log', $response->getData()['results'][0]['label']);
	}//end testLogActionsForwardsTheEntryToTheNodeRegistry()

	/**
	 * An absent entry degrades to an empty action list rather than failing —
	 * losing the log an operator is reading is the worse outcome.
	 *
	 * @return void
	 */
	public function testLogActionsReturnsAnEmptyListForAnAbsentEntry(): void {
		$this->request->method('getParam')->willReturn(null);

		$this->nodes->expects($this->once())
			->method('logActions')
			->with([])
			->willReturn([]);

		$response = $this->controller->logActions();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([], $response->getData()['results']);
	}//end testLogActionsReturnsAnEmptyListForAnAbsentEntry()

	/**
	 * Adoption makes the CALLER the owner — the body is never consulted.
	 *
	 * The service receives the flow the organisation-scoped `find()` loaded
	 * and nothing else: there is no parameter a request could smuggle a
	 * different uid through, which is the security property of the seam.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function testAdoptSetsTheCallerAsOwner(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');

		$adopted = new Flow();
		$adopted->setUuid('flow-1');
		$adopted->setOwner('admin');

		$this->flows->expects($this->once())->method('find')->with('flow-1')->willReturn($flow);
		$this->flows->expects($this->once())->method('adopt')->with($flow)->willReturn($adopted);
		// The body must be irrelevant: the controller never reads it.
		$this->request->expects($this->never())->method('getParams');

		$response = $this->controller->adopt('flow-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('admin', $response->getData()['owner']);
	}//end testAdoptSetsTheCallerAsOwner()

	/**
	 * Without the `flow.update` right the adoption never reaches the service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function testAdoptIsRefusedWithoutTheRight(): void {
		$denying = $this->createMock(\OCA\OpenRegister\Service\OpenRegisterActionAuthService::class);
		$denying->method('can')->willReturn(false);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $denying),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$this->flows->expects($this->never())->method('adopt');

		$this->assertSame(403, $controller->adopt('flow-1')->getStatus());
	}//end testAdoptIsRefusedWithoutTheRight()

	/**
	 * No session, no adoption: there is nobody to become the owner.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function testAdoptRequiresASession(): void {
		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($anonymous, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$this->flows->expects($this->never())->method('adopt');

		$this->assertSame(401, $controller->adopt('flow-1')->getStatus());
	}//end testAdoptRequiresASession()

	/**
	 * A flow the caller may not see answers the same 404 a missing one does —
	 * the adopt route must not become an oracle for other tenants' flow ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function testAdoptAnswersNotFoundForAFlowTheCallerMayNotSee(): void {
		$this->flows->method('find')->willThrowException(
			new \OCP\AppFramework\Db\DoesNotExistException('No such flow')
		);
		$this->flows->expects($this->never())->method('adopt');

		$this->assertSame(404, $this->controller->adopt('foreign-flow')->getStatus());
	}//end testAdoptAnswersNotFoundForAFlowTheCallerMayNotSee()

	/**
	 * Adoption is not a takeover: a flow that already belongs to someone else
	 * answers a machine-readable 409.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function testAdoptAnswersConflictWhenAlreadyOwned(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOwner('bob');

		$this->flows->method('find')->willReturn($flow);
		$this->flows->method('adopt')->willThrowException(
			new \OCA\OpenRegister\Service\Flow\FlowAdoptionRefused(
				reason: \OCA\OpenRegister\Service\Flow\FlowAdoptionRefused::REASON_ALREADY_OWNED,
				message: 'This flow already belongs to "bob". Adoption is not a takeover.'
			)
		);

		$response = $this->controller->adopt('flow-1');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('already-owned', $response->getData()['reason']);
	}//end testAdoptAnswersConflictWhenAlreadyOwned()

	// =========================================================================
	// The BPMN interchange pair. Both endpoints shipped publicly reachable
	// with no contract test at all, which is gate-25's finding: a wire
	// contract nobody asserts is a contract only the implementation knows.
	// =========================================================================

	/**
	 * A flow this caller may read comes back as a BPMN file, not JSON.
	 *
	 * @return void
	 */
	public function testExportBpmnAnswersTheFlowAsAnXmlDownload(): void {
		$this->flows->method('find')->willReturn($this->exportableFlow());

		$response = $this->controller->exportBpmn('7f1e2a10-0000-4000-8000-000000000001');

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$this->assertStringContainsString('Bezwaar behandelen.bpmn', (string)$response->getHeaders()['Content-Disposition']);
		$xml = $response->render();
		$this->assertStringContainsString('<bpmn:definitions', $xml);
		$this->assertStringContainsString('Bezwaar behandelen', $xml);
	}//end testExportBpmnAnswersTheFlowAsAnXmlDownload()

	/**
	 * An unknown uuid is a 404 that names it, not a blank file.
	 *
	 * @return void
	 */
	public function testExportBpmnAnswers404WhenNoFlowCarriesThatUuid(): void {
		$this->flows->method('find')->willThrowException(new \RuntimeException('gone'));

		$response = $this->controller->exportBpmn('no-such-flow');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(404, $response->getStatus());
		$this->assertStringContainsString('no-such-flow', $response->getData()['error']);
	}//end testExportBpmnAnswers404WhenNoFlowCarriesThatUuid()

	/**
	 * A document the OMG schema refuses is answered as malformed, with no
	 * report: nothing was mapped, so a report would describe constructs when
	 * the problem is the file.
	 *
	 * @return void
	 */
	public function testImportBpmnAnswersMalformedForADocumentTheSchemaRefuses(): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) {
				if ($key === 'xml') {
					return '<nonsense/>';
				}

				return $default;
			}
		);

		$response = $this->controller->importBpmn();

		$this->assertSame(422, $response->getStatus());
		$this->assertTrue($response->getData()['malformed']);
		$this->assertArrayNotHasKey('report', $response->getData());
	}//end testImportBpmnAnswersMalformedForADocumentTheSchemaRefuses()

	/**
	 * A readable file becomes a stored flow, and the report comes back with
	 * it. The report is the point of the endpoint: a lenient import that
	 * dropped three constructs and answered 201 with only a flow is what this
	 * whole surface was written against.
	 *
	 * @return void
	 */
	public function testImportBpmnStoresTheFlowAndReturnsTheReport(): void {
		$xml = (new \OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter(
			vocabulary: new \OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary(),
			validator: new \OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator()
		))->export(flow: $this->exportableFlow());

		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($xml) {
				if ($key === 'xml') {
					return $xml;
				}

				return $default;
			}
		);

		$stored = new Flow();
		$stored->setUuid('7f1e2a10-0000-4000-8000-000000000001');
		$stored->setName('Bezwaar behandelen');
		$this->flows->expects($this->once())->method('save')->willReturn($stored);

		$response = $this->controller->importBpmn();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('Bezwaar behandelen', $response->getData()['flow']['name']);
		$this->assertArrayHasKey('report', $response->getData());
	}//end testImportBpmnStoresTheFlowAndReturnsTheReport()

	/**
	 * A file sent as a multipart upload (field `file`) imports the same way a
	 * raw body does: the browser's file picker posts a form, not an XML body.
	 *
	 * @return void
	 */
	public function testImportBpmnReadsAMultipartUpload(): void {
		$xml = (new \OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter(
			vocabulary: new \OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary(),
			validator: new \OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator()
		))->export(flow: $this->exportableFlow());

		$tmp = tempnam(sys_get_temp_dir(), 'bpmn');
		file_put_contents($tmp, $xml);

		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => $default
		);
		$this->request->method('getUploadedFile')->willReturnCallback(
			static fn (string $key) => ($key === 'file' ? ['name' => 'bezwaar.bpmn', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($xml)] : null)
		);

		$stored = new Flow();
		$stored->setUuid('7f1e2a10-0000-4000-8000-000000000001');
		$stored->setName('Bezwaar behandelen');
		$this->flows->expects($this->once())->method('save')->willReturn($stored);

		$response = $this->controller->importBpmn();
		unlink($tmp);

		$this->assertSame(201, $response->getStatus());
		$this->assertArrayHasKey('report', $response->getData());
	}//end testImportBpmnReadsAMultipartUpload()

	/**
	 * An upload that failed in transit is answered 400 and names the upload,
	 * rather than reaching the importer as an empty document and coming back
	 * as "malformed", which would send the user hunting in a file that is fine.
	 *
	 * @return void
	 */
	public function testImportBpmnRefusesAFailedUploadWith400(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => $default
		);
		$this->request->method('getUploadedFile')->willReturn(
			['name' => 'bezwaar.bpmn', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0]
		);
		$this->flows->expects($this->never())->method('save');

		$response = $this->controller->importBpmn();

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['malformed']);
		$this->assertStringContainsString('upload', $response->getData()['error']);
	}//end testImportBpmnRefusesAFailedUploadWith400()

	/**
	 * A flow the exporter can serialise, borrowed from the round-trip suite.
	 *
	 * @return Flow The flow.
	 */
	private function exportableFlow(): Flow {
		$flow = new Flow();
		$flow->setUuid('7f1e2a10-0000-4000-8000-000000000001');
		$flow->setName('Bezwaar behandelen');
		$flow->setNodes(
			[
				['id' => 'start', 'name' => 'Start', 'type' => 'openregister.trigger-manual'],
				['id' => 'mail', 'name' => 'Stuur mail', 'type' => 'openregister.send-email', 'config' => ['to' => 'a@b.nl']],
				['id' => 'klaar', 'name' => 'Klaar', 'type' => 'openregister.end'],
			]
		);
		$flow->setEdges(
			[
				['id' => 'e1', 'from' => 'start', 'to' => 'mail'],
				['id' => 'e2', 'from' => 'mail', 'to' => 'klaar'],
			]
		);

		return $flow;
	}//end exportableFlow()

	/**
	 * A state key that is not a list serves no rows, and a slot holding a bare value shows it as the holder.
	 *
	 * @return void
	 */
	public function testStateListServesBareHoldersAndNothingForANonList(): void {
		$state = new \OCA\OpenRegister\Db\FlowState();
		$state->setFlowId('flow-1');
		$state->setState(['slots' => ['1' => 'issue-9', '2' => null], 'counter' => 7]);

		$mapper = $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class);
		$mapper->method('findByFlow')->willReturn($state);

		$list = 'slots';
		$this->request->method('getParam')->willReturnCallback(static function (string $key, $default = null) use (&$list) {
			return ($key === 'list') ? $list : $default;
		});

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$mapper,
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$data = $controller->state(flowId: 'flow-1')->getData();
		$this->assertSame([['slot' => 1, 'holder' => 'issue-9'], ['slot' => 2]], $data['results']);

		$list = 'counter';
		$data = $controller->state(flowId: 'flow-1')->getData();
		$this->assertSame([[], 0], [$data['results'], $data['total']]);
	}//end testStateListServesBareHoldersAndNothingForANonList()

	/**
	 * A flow posted as the whole body, not under `flow`, is validated as that body.
	 *
	 * @return void
	 */
	public function testValidateReadsTheWholeBodyWhenNoFlowKeyIsSent(): void {
		$body = ['name' => 'plain', 'nodes' => [], 'edges' => []];
		$this->request->method('getParam')->willReturn(null);
		$this->request->method('getParams')->willReturn($body);
		$this->preflight->expects($this->once())->method('looksLikeFlow')->with($body)->willReturn(true);
		$this->preflight->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);

		$data = $this->controller->validate()->getData();

		$this->assertTrue($data['valid']);
	}//end testValidateReadsTheWholeBodyWhenNoFlowKeyIsSent()

	/**
	 * `?enabled=` is read as a boolean and forwarded.
	 *
	 * @return void
	 */
	public function testIndexForwardsTheEnabledFilterAsABoolean(): void {
		$this->stubParams(['enabled' => 'false']);

		$this->flows->expects($this->once())
			->method('findAll')
			->with(null, null, false, 100, 0)
			->willReturn([]);
		$this->flows->method('count')->willReturn(0);

		$this->assertSame(200, $this->controller->index()->getStatus());
	}//end testIndexForwardsTheEnabledFilterAsABoolean()

	/**
	 * An import without `xml` and without an upload reads the raw body, which is empty here: refused 422, nothing stored.
	 *
	 * @return void
	 */
	public function testImportBpmnWithoutXmlOrUploadReadsTheEmptyBodyIsRefused(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => $default
		);
		$this->request->expects($this->once())->method('getUploadedFile')->with('file')->willReturn(null);
		$this->flows->expects($this->never())->method('save');

		$response = $this->controller->importBpmn();

		$this->assertSame(422, $response->getStatus());
		$this->assertNotSame('', (string)$response->getData()['error']);
	}//end testImportBpmnWithoutXmlOrUploadReadsTheEmptyBodyIsRefused()

	/**
	 * A session that ends between the right check and the restricted-step check is refused as not signed in.
	 *
	 * @return void
	 */
	public function testCreateRefusesWhenTheSessionEndsBeforeTheStepCheck(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$this->request->method('getParams')->willReturn(['name' => 'Bezwaar', 'nodes' => [], 'edges' => []]);
		$this->flows->expects($this->never())->method('save');

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->eventCatalog,
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($session, $this->groupManager, $this->actionAuth),
			$this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class)
		);

		$response = $controller->create();

		$this->assertSame([401, ['error' => 'Not signed in.']], [$response->getStatus(), $response->getData()]);
	}//end testCreateRefusesWhenTheSessionEndsBeforeTheStepCheck()

	/**
	 * Update a scheduled, enabled flow through a controller whose version service answers $versions.
	 *
	 * @param array<int, \OCA\OpenRegister\Db\FlowVersion> $versions The flow's versions.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private function enableScheduledFlow(array $versions): array {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setEnabled(true);
		$flow->setTrigger(Flow::TRIGGER_SCHEDULE);
		$this->flows->method('find')->willReturn(new Flow());
		$this->flows->method('save')->willReturn($flow);
		$this->flows->method('issuedWebhookSecrets')->willReturn([]);
		$this->request->method('getParams')->willReturn(['enabled' => true]);
		$this->preflight->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);

		$versionService = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowVersionService::class);
		$versionService->method('versionsOf')->with('flow-1')->willReturn($versions);

		$controller = FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->nodes,
			$this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->preflight,
			$this->flows,
			$this->access($this->userSession, $this->groupManager, $this->actionAuth),
			$versionService
		);

		$response = $controller->update(id: 'flow-1');
		$this->assertSame(200, $response->getStatus());

		return $response->getData();
	}//end enableScheduledFlow()

	/**
	 * A version in the given lifecycle state.
	 *
	 * @param string $status The version's status.
	 *
	 * @return \OCA\OpenRegister\Db\FlowVersion The version.
	 */
	private function versionIn(string $status): \OCA\OpenRegister\Db\FlowVersion {
		$version = new \OCA\OpenRegister\Db\FlowVersion();
		$version->setStatus($status);

		return $version;
	}//end versionIn()

	/**
	 * Enabling a scheduled flow that has only a draft says it will not fire until a version is published.
	 *
	 * @return void
	 */
	public function testEnablingAnUnpublishedScheduledFlowWarnsItWillNotFire(): void {
		$data = $this->enableScheduledFlow(versions: [$this->versionIn(status: \OCA\OpenRegister\Db\FlowVersion::STATUS_DRAFT)]);

		$this->assertCount(1, $data['warnings']);
		$this->assertSame(\OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::REASON_NO_PUBLISHED_VERSION, $data['warnings'][0]['reason']);
		$this->assertStringContainsString('will not fire', $data['warnings'][0]['detail']);
	}//end testEnablingAnUnpublishedScheduledFlowWarnsItWillNotFire()

	/**
	 * A scheduled flow with a published version, even under an open draft, gets no such warning.
	 *
	 * @return void
	 */
	public function testAPublishedScheduledFlowGetsNoUnpublishedWarning(): void {
		$data = $this->enableScheduledFlow(
			versions: [
				$this->versionIn(status: \OCA\OpenRegister\Db\FlowVersion::STATUS_DRAFT),
				$this->versionIn(status: \OCA\OpenRegister\Db\FlowVersion::STATUS_PUBLISHED),
			]
		);

		$this->assertSame([], $data['warnings']);
	}//end testAPublishedScheduledFlowGetsNoUnpublishedWarning()
}//end class
