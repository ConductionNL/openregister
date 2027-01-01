<?php

/**
 * The refusals of FlowController's read, create, update, delete and run.
 *
 * Each refusal has its own status so the editor can tell the author what to
 * do: 401 without a session, 400 for a flow without a name, 404 for a flow
 * that is not there (or not visible), 403 for an edit by someone who is not
 * the owner, 409 for a lifecycle state or a dead end. A delete that goes
 * through answers an empty 200.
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowController;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDeadEnd;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefused;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\OpenRegisterActionAuthService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowControllerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Refusal statuses of the flow CRUD and run endpoints.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FlowController::class)]
#[UsesTrait(\OCA\OpenRegister\Controller\Support\FlowLifecycleRefusalTrait::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowEditRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEnd::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeTypes::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnMappingReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard::class)]
#[UsesClass(\OCA\OpenRegister\Exception\BpmnImportRefused::class)]
#[UsesClass(\OCA\OpenRegister\Exception\BpmnSchemaInvalid::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowControllerCrudRefusalsTest extends TestCase {

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The flow store, mocked.
	 *
	 * @var FlowService&MockObject
	 */
	private FlowService&MockObject $flows;

	/**
	 * The session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Build the mocks; the rights matrix allows every action.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request     = $this->createMock(IRequest::class);
		$this->flows       = $this->createMock(FlowService::class);
		$this->userSession = $this->createMock(IUserSession::class);
	}//end setUp()

	/**
	 * The controller, with an administrator signed in unless told otherwise.
	 *
	 * @param bool                                                              $signedIn Whether a user is signed in.
	 * @param \OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnInterchangeInterface|null $bpmn     The BPMN interchange; null for the real one.
	 *
	 * @return FlowController
	 */
	private function controller(bool $signedIn = true, ?\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnInterchangeInterface $bpmn = null, ?FlowVersionService $versions = null): FlowController {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('admin');
		}

		$this->userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);
		$actionAuth = $this->createMock(OpenRegisterActionAuthService::class);
		$actionAuth->method('can')->willReturn(true);

		return FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->createMock(FlowNodeRegistry::class),
			$this->createMock(FlowStateMapper::class),
			$this->createMock(FlowNodePreflight::class),
			$this->flows,
			new FlowAccess(
				userSession: $this->userSession,
				groupManager: $groupManager,
				actionAuth: $actionAuth
			),
			($versions ?? $this->createMock(FlowVersionService::class)),
			bpmn: $bpmn
		);
	}//end controller()

	/**
	 * Without a session the endpoints answer 401 and touch no flow.
	 *
	 * @return void
	 */
	public function testWithoutASessionEveryEndpointAnswers401(): void {
		$this->flows->expects($this->never())->method('find');
		$this->flows->expects($this->never())->method('delete');
		$controller = $this->controller(signedIn: false);

		foreach ([$controller->show(id: 'f-1'), $controller->destroy(id: 'f-1'), $controller->create()] as $response) {
			$this->assertSame(401, $response->getStatus());
			$this->assertSame(['error' => 'Not signed in.'], $response->getData());
		}
	}//end testWithoutASessionEveryEndpointAnswers401()

	/**
	 * Showing a flow that is not there answers 404.
	 *
	 * @return void
	 */
	public function testShowingAMissingFlowAnswers404(): void {
		$this->flows->method('find')->willThrowException(new DoesNotExistException('none'));

		$response = $this->controller()->show(id: 'missing');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'No such flow'], $response->getData());
	}//end testShowingAMissingFlowAnswers404()

	/**
	 * A flow without a name, or with only spaces as its name, is not stored.
	 *
	 * @return void
	 */
	public function testAFlowWithoutANameIsNotStored(): void {
		$this->request->method('getParams')->willReturnOnConsecutiveCalls([], ['name' => '   ']);
		$this->flows->expects($this->never())->method('save');
		$controller = $this->controller();

		foreach ([$controller->create(), $controller->create()] as $response) {
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => 'A flow needs a name.'], $response->getData());
		}
	}//end testAFlowWithoutANameIsNotStored()

	/**
	 * Updating a flow that is not there answers 404 and stores nothing.
	 *
	 * @return void
	 */
	public function testUpdatingAMissingFlowAnswers404(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Renamed']);
		$this->flows->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->flows->expects($this->never())->method('save');

		$response = $this->controller()->update(id: 'missing');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'No such flow'], $response->getData());
	}//end testUpdatingAMissingFlowAnswers404()

	/**
	 * An edit by someone who is not the owner answers 403 with the refusal's message.
	 *
	 * @return void
	 */
	public function testAnEditByANonOwnerAnswers403(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Renamed']);
		$this->flows->method('find')->willThrowException(new FlowEditRefused());

		$response = $this->controller()->update(id: 'f-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(
			['error' => 'Only the owner of this flow can change it. A share lets you see or run it, not edit it.'],
			$response->getData()
		);
	}//end testAnEditByANonOwnerAnswers403()

	/**
	 * A lifecycle step on a flow the caller may update but does not own answers 403 and changes no version.
	 *
	 * @return void
	 */
	public function testDeprecatingAFlowYouDoNotOwnAnswers403AndDeprecatesNothing(): void {
		$this->flows->method('find')->willReturn(new \OCA\OpenRegister\Db\Flow());
		$this->flows->method('assertEditable')->willThrowException(new FlowEditRefused('Not yours.'));
		$versions = $this->createMock(FlowVersionService::class);
		$versions->expects($this->never())->method('deprecate');

		$response = $this->controller(versions: $versions)->deprecate(id: 'f-1');

		$this->assertSame([403, ['error' => 'Not yours.']], [$response->getStatus(), $response->getData()]);
	}//end testDeprecatingAFlowYouDoNotOwnAnswers403AndDeprecatesNothing()

	/**
	 * A delete that goes through answers an empty 200.
	 *
	 * @return void
	 */
	public function testADeleteAnswersAnEmpty200(): void {
		$this->flows->expects($this->once())->method('delete')->with('f-1');

		$response = $this->controller()->destroy(id: 'f-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([], $response->getData());
	}//end testADeleteAnswersAnEmpty200()

	/**
	 * Deleting a flow that is not there answers 404.
	 *
	 * @return void
	 */
	public function testDeletingAMissingFlowAnswers404(): void {
		$this->flows->method('delete')->willThrowException(new DoesNotExistException('none'));

		$response = $this->controller()->destroy(id: 'missing');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'No such flow'], $response->getData());
	}//end testDeletingAMissingFlowAnswers404()

	/**
	 * A delete by someone who is not the owner answers 403.
	 *
	 * @return void
	 */
	public function testADeleteByANonOwnerAnswers403(): void {
		$this->flows->method('delete')->willThrowException(new FlowEditRefused('Not yours.'));

		$response = $this->controller()->destroy(id: 'f-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Not yours.'], $response->getData());
	}//end testADeleteByANonOwnerAnswers403()

	/**
	 * A delete while a run has not finished answers 409 with the reason and the flow.
	 *
	 * @return void
	 */
	public function testADeleteWhileARunIsInFlightAnswers409(): void {
		$this->flows->method('delete')->willThrowException(
			new FlowLifecycleRefused(reason: FlowLifecycleRefused::REASON_RUNS_IN_FLIGHT, flowId: 'f-1', state: 'published')
		);

		$response = $this->controller()->destroy(id: 'f-1');
		$body     = $response->getData();

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(FlowLifecycleRefused::REASON_RUNS_IN_FLIGHT, $body['reason']);
		$this->assertSame('published', $body['lifecycleStatus']);
		$this->assertSame('f-1', $body['flowId']);
		$this->assertStringStartsWith('This flow cannot be deleted while one of its runs has not finished.', $body['error']);
	}//end testADeleteWhileARunIsInFlightAnswers409()

	/**
	 * Running a flow whose token cannot leave a node answers 409 naming those nodes.
	 *
	 * @return void
	 */
	public function testRunningADeadEndFlowNamesTheNodes(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $default
		);
		$this->flows->method('run')->willThrowException(new FlowDeadEnd(nodeIds: ['step-2']));

		$response = $this->controller()->run(id: 'f-1');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['step-2'], $response->getData()['nodes']);
		$this->assertNotSame('', $response->getData()['error']);
	}//end testRunningADeadEndFlowNamesTheNodes()

	/**
	 * A node refusing its own config is the author's mistake: 400 with the node's message, not a 500.
	 *
	 * @return void
	 */
	public function testANodeRefusingItsConfigIsA400(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Nightly']);
		$this->flows->method('save')->willThrowException(new \InvalidArgumentException('The schedule trigger needs a cron expression.'));

		$response = $this->controller()->create();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'The schedule trigger needs a cron expression.'], $response->getData());
	}//end testANodeRefusingItsConfigIsA400()

	/**
	 * Saving over a published version is the flow's state refusing, a 409 with the reason; the same on update.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-editing-a-published-flow-is-refused
	 */
	public function testSavingOverAPublishedVersionIsA409(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Nightly']);
		$this->flows->method('find')->willReturn(new \OCA\OpenRegister\Db\Flow());
		$this->flows->method('save')->willThrowException(
			new FlowLifecycleRefused(reason: FlowLifecycleRefused::REASON_IMMUTABLE, flowId: 'f-1', state: 'published')
		);
		$controller = $this->controller();

		foreach ([$controller->create(), $controller->update(id: 'f-1')] as $response) {
			$this->assertSame(409, $response->getStatus());
			$this->assertSame(FlowLifecycleRefused::REASON_IMMUTABLE, $response->getData()['reason']);
			$this->assertSame('published', $response->getData()['lifecycleStatus'], 'the reason names the lifecycle state');
		}
	}//end testSavingOverAPublishedVersionIsA409()

	/**
	 * A strict import that does not map everything is refused with the report, and nothing is stored.
	 *
	 * @return void
	 */
	public function testAStrictImportThatLosesSomethingIsRefusedWithTheReport(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => match ($key) {
				'xml' => '<bpmn:definitions/>',
				'strict' => 'yes',
				default => $default,
			}
		);
		$bpmn = $this->createMock(\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnInterchangeInterface::class);
		$bpmn->expects($this->never())->method('import');
		$bpmn->method('importStrictly')->willThrowException(
			new \OCA\OpenRegister\Exception\BpmnImportRefused('Two constructs do not map.', new \OCA\OpenRegister\Service\Flow\Bpmn\BpmnMappingReport())
		);
		$this->flows->expects($this->never())->method('save');

		$response = $this->controller(bpmn: $bpmn)->importBpmn();

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('Two constructs do not map.', $response->getData()['error']);
		$this->assertFalse($response->getData()['malformed']);
		$this->assertArrayHasKey('report', $response->getData());
	}//end testAStrictImportThatLosesSomethingIsRefusedWithTheReport()

	/**
	 * A document that maps but cannot be stored is a 422 saying so, with the report.
	 *
	 * @return void
	 */
	public function testAnImportThatCannotBeStoredSaysSoWithTheReport(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'xml' ? '<bpmn:definitions/>' : $default)
		);
		$bpmn = $this->createMock(\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnInterchangeInterface::class);
		$bpmn->method('import')->willReturn(['flow' => ['name' => 'Bezwaar'], 'report' => new \OCA\OpenRegister\Service\Flow\Bpmn\BpmnMappingReport()]);
		$this->flows->method('save')->willThrowException(new \RuntimeException('duplicate trigger'));

		$response = $this->controller(bpmn: $bpmn)->importBpmn();

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('The file was read but the flow could not be stored: duplicate trigger', $response->getData()['error']);
		$this->assertArrayHasKey('report', $response->getData());
	}//end testAnImportThatCannotBeStoredSaysSoWithTheReport()

	/**
	 * Our own export failing the BPMN schema is a server error naming the element and line.
	 *
	 * @return void
	 */
	public function testAnExportOurSchemaRefusesIsA500NamingTheElement(): void {
		$this->flows->method('find')->willReturn(new \OCA\OpenRegister\Db\Flow());
		$bpmn = $this->createMock(\OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnInterchangeInterface::class);
		$bpmn->method('export')->willThrowException(
			new \OCA\OpenRegister\Exception\BpmnSchemaInvalid('Element not allowed here.', violationLine: 12, element: 'bpmn:task')
		);

		$response = $this->controller(bpmn: $bpmn)->exportBpmn('f-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Element not allowed here.', 'element' => 'bpmn:task', 'line' => 12], $response->getData());
	}//end testAnExportOurSchemaRefusesIsA500NamingTheElement()
}//end class
