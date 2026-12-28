<?php

/**
 * FlowRedeclareController: re-declare the runAs of a batch of flows the caller may update.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowRedeclareController;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowRedeclaration;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Who may re-declare, what a bad request answers, and one result per distinct flow.
 */
#[CoversClass(FlowRedeclareController::class)]
class FlowRedeclareControllerTest extends TestCase {

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The flow service.
	 *
	 * @var FlowServiceInterface&MockObject
	 */
	private FlowServiceInterface&MockObject $flows;

	/**
	 * The re-declaration.
	 *
	 * @var FlowRedeclaration&MockObject
	 */
	private FlowRedeclaration&MockObject $redeclaration;

	/**
	 * Who is signed in and what they may do.
	 *
	 * @var FlowAccessInterface&MockObject
	 */
	private FlowAccessInterface&MockObject $access;

	/**
	 * The controller under test.
	 *
	 * @var FlowRedeclareController
	 */
	private FlowRedeclareController $controller;

	/**
	 * Build the controller over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request       = $this->createMock(IRequest::class);
		$this->flows         = $this->createMock(FlowServiceInterface::class);
		$this->redeclaration = $this->createMock(FlowRedeclaration::class);
		$this->access        = $this->createMock(FlowAccessInterface::class);
		$this->controller    = new FlowRedeclareController($this->request, $this->flows, $this->redeclaration, $this->access);
	}//end setUp()

	/**
	 * A signed-in user named alice.
	 *
	 * @return IUser
	 */
	private function alice(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');

		return $user;
	}//end alice()

	/**
	 * Nobody signed in gets 401 and nothing is re-declared.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsUnauthorised(): void {
		$this->access->method('currentUser')->willReturn(null);
		$this->redeclaration->expects($this->never())->method('redeclare');

		$response = $this->controller->redeclare();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not signed in.'], $response->getData());
	}//end testNobodySignedInIsUnauthorised()

	/**
	 * A user without the flow.update right gets 403 and nothing is re-declared.
	 *
	 * @return void
	 */
	public function testAUserWithoutTheUpdateRightIsForbidden(): void {
		$alice = $this->alice();
		$this->access->method('currentUser')->willReturn($alice);
		$this->access->expects($this->once())->method('may')->with($alice, 'flow.update')->willReturn(false);
		$this->redeclaration->expects($this->never())->method('redeclare');

		$response = $this->controller->redeclare();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'You do not have the "flow.update" right.'], $response->getData());
	}//end testAUserWithoutTheUpdateRightIsForbidden()

	/**
	 * A missing, non-list or empty flows parameter is a bad request.
	 *
	 * @return void
	 */
	public function testARequestWithoutFlowsIsABadRequest(): void {
		$this->access->method('currentUser')->willReturn($this->alice());
		$this->access->method('may')->willReturn(true);

		foreach ([null, 'uuid-1', []] as $flows) {
			$request = $this->createMock(IRequest::class);
			$request->method('getParam')->with('flows')->willReturn($flows);
			$controller = new FlowRedeclareController($request, $this->flows, $this->redeclaration, $this->access);

			$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->redeclare()->getStatus());
		}
	}//end testARequestWithoutFlowsIsABadRequest()

	/**
	 * Each distinct flow gets one result in request order: re-declared, not found or not editable.
	 *
	 * @return void
	 */
	public function testEveryDistinctFlowGetsOneResultInRequestOrder(): void {
		$this->access->method('currentUser')->willReturn($this->alice());
		$this->access->method('may')->willReturn(true);
		$this->request->method('getParam')->with('flows')->willReturn(['f-ok', 'f-missing', 'f-ok', 'f-shared']);

		$flow = new Flow();
		$this->flows->method('find')->willReturnCallback(
			static function (string $uuid) use ($flow): Flow {
				if ($uuid === 'f-missing') {
					throw new DoesNotExistException('gone');
				}

				return $flow;
			}
		);
		$this->flows->method('assertEditable')->willReturnCallback(
			function () use ($flow): void {
				static $calls = 0;
				$calls++;
				if ($calls === 2) {
					throw new FlowEditRefused('Only the owner may.');
				}
			}
		);
		$this->redeclaration->expects($this->once())->method('redeclare')->with($flow, 'alice')->willReturn(['status' => 'redeclared']);

		$response = $this->controller->redeclare();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'results' => [
					['flow' => 'f-ok', 'status' => 'redeclared'],
					['flow' => 'f-missing', 'status' => 'refused', 'reason' => 'not-found', 'detail' => 'No such flow.'],
					['flow' => 'f-shared', 'status' => 'refused', 'reason' => 'not-editable', 'detail' => 'Only the owner may.'],
				],
			],
			$response->getData()
		);
	}//end testEveryDistinctFlowGetsOneResultInRequestOrder()
}//end class
