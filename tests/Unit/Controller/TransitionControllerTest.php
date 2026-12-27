<?php

/**
 * TransitionController status-code contract tests.
 *
 * Pins the F03 verdict that a `NotAuthorizedException` from the
 * TransitionEngine maps to HTTP 403, separately from the 422 used
 * for invalid-transition and the 404 used for missing-object. A
 * future try/catch reorder or wrapper-layer exception change must
 * trip these tests rather than silently flipping the verdict.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\TransitionController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Exception\LifecycleProviderException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @coversDefaultClass \OCA\OpenRegister\Controller\TransitionController
 */
class TransitionControllerTest extends TestCase {

	private TransitionController $controller;

	private TransitionEngine&MockObject $engine;

	private IRequest&MockObject $request;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->engine = $this->createMock(TransitionEngine::class);
		$this->controller = new TransitionController(
			$this->request,
			$this->engine
		);
	}//end setUp()

	/**
	 * Stub the request body params (the controller reads `action` and `data`).
	 *
	 * @param array<string, mixed> $params Body params by name.
	 *
	 * @return void
	 */
	private function stubParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key) use ($params) {
				return $params[$key] ?? null;
			}
		);
	}//end stubParams()

	/**
	 * Happy path — engine returns the saved object, controller returns 200.
	 *
	 * @return void
	 */
	public function testTransitionReturnsOk(): void {
		$this->stubParams(['action' => 'open']);
		$object = new ObjectEntity();
		$this->engine->method('transition')->willReturn($object);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testTransitionReturnsOk()

	/**
	 * Missing `action` body field is a client error.
	 *
	 * @return void
	 */
	public function testTransitionReturns400WhenActionMissing(): void {
		$this->stubParams([]);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testTransitionReturns400WhenActionMissing()

	/**
	 * R08 / F03 contract: engine raising NotAuthorizedException becomes 403.
	 *
	 * @return void
	 */
	public function testTransitionReturnsForbiddenOnPermissionDenied(): void {
		$this->stubParams(['action' => 'open']);
		$this->engine->method('transition')->willThrowException(
			new NotAuthorizedException(message: 'You do not have permission to transition object "obj-1".')
		);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$body = $response->getData();
		$this->assertIsArray($body);
		$this->assertSame(
			'You do not have permission to transition object "obj-1".',
			$body['error'] ?? null
		);
	}//end testTransitionReturnsForbiddenOnPermissionDenied()

	/**
	 * Engine RuntimeException (missing object/schema/disallowed) → 422.
	 *
	 * @return void
	 */
	public function testTransitionReturns422OnRuntimeError(): void {
		$this->stubParams(['action' => 'open']);
		$this->engine->method('transition')->willThrowException(
			new RuntimeException('Transition "open" is not allowed from current state "closed".')
		);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
	}//end testTransitionReturns422OnRuntimeError()

	/**
	 * A provider that BROKE is not a move that was refused → 502, not 422.
	 *
	 * `LifecycleProviderException` extends `RuntimeException`, so this passes
	 * only while it is caught ahead of the 422 branch. Reordering the
	 * try/catch silently turns "the workflow template will not parse" into
	 * "your move was declined", which a handler acts on by trying something
	 * else instead of calling someone.
	 *
	 * @return void
	 */
	public function testTransitionReturns502WhenTheProviderCannotApplyTheMove(): void {
		$this->stubParams(['action' => 'lc-start']);
		$this->engine->method('transition')->willThrowException(
			new LifecycleProviderException('Lifecycle provider "x" could not apply action "lc-start".')
		);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
	}//end testTransitionReturns502WhenTheProviderCannotApplyTheMove()

	/**
	 * A provider that REFUSED the move keeps the 422, with its own sentence.
	 *
	 * The pair with the 502 above: together they are what makes either status
	 * readable. A refusal is the app answering in its own vocabulary, so the
	 * message is the thing the user is shown.
	 *
	 * @return void
	 */
	public function testTransitionReturns422WhenTheProviderRefusesTheMove(): void {
		$this->stubParams(['action' => 'lc-start']);
		$this->engine->method('transition')->willThrowException(
			new RuntimeException('De bezwaartermijn is verstreken.')
		);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(
			['error' => 'De bezwaartermijn is verstreken.'],
			$response->getData()
		);
	}//end testTransitionReturns422WhenTheProviderRefusesTheMove()

	/**
	 * An object that is GONE is neither → 404, the status the read half of
	 * this pair already answers for the same condition.
	 *
	 * @return void
	 */
	public function testTransitionReturns404OnMissingObject(): void {
		$this->stubParams(['action' => 'lc-start']);
		$this->engine->method('transition')->willThrowException(
			new LifecycleSubjectNotFoundException('Object "obj-1" not found.')
		);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testTransitionReturns404OnMissingObject()

	/**
	 * The optional `data` body param is forwarded to the engine untouched.
	 *
	 * @return void
	 */
	public function testTransitionForwardsDataToEngine(): void {
		$this->stubParams(['action' => 'submit', 'data' => ['hours' => 8]]);
		$object = new ObjectEntity();
		$this->engine->expects($this->once())
			->method('transition')
			->with('obj-1', 'submit', ['hours' => 8])
			->willReturn($object);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testTransitionForwardsDataToEngine()

	/**
	 * A `data` value that is not an object/array is a client error, rejected
	 * before the engine is ever consulted.
	 *
	 * @return void
	 */
	public function testTransitionReturns400WhenDataIsNotAnObject(): void {
		$this->stubParams(['action' => 'submit', 'data' => 'not-an-object']);
		$this->engine->expects($this->never())->method('transition');

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testTransitionReturns400WhenDataIsNotAnObject()

	/**
	 * Engine rejecting the payload against the transition's `inputs`
	 * allowlist maps to 400 with the offending fields machine-readable,
	 * distinct from the 422 used for a refused transition.
	 *
	 * @return void
	 */
	public function testTransitionReturns400OnInvalidTransitionInput(): void {
		$this->stubParams(['action' => 'submit', 'data' => ['bogus' => 1]]);
		$this->engine->method('transition')->willThrowException(
			new InvalidTransitionInputException(
				message: 'Transition "submit" does not accept input field(s): "bogus".',
				fields: ['bogus']
			)
		);

		$response = $this->controller->transition('obj-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$body = $response->getData();
		$this->assertIsArray($body);
		$this->assertSame(
			'Transition "submit" does not accept input field(s): "bogus".',
			$body['error'] ?? null
		);
		$this->assertSame(['bogus'], $body['fields'] ?? null);
	}//end testTransitionReturns400OnInvalidTransitionInput()

	/**
	 * The old list keeps its shape for one release and names its successor.
	 *
	 * @return void
	 */
	public function testAvailableActionsIsDeprecatedTowardsTheActionsList(): void {
		$this->engine->method('availableActions')->willReturn([['action' => 'finish']]);

		$response = $this->controller->availableActions('obj-1');

		$this->assertSame(['actions' => [['action' => 'finish']]], $response->getData());
		$this->assertSame('true', $response->getHeaders()['Deprecation']);
		$this->assertStringContainsString('/actions>; rel="successor-version"', $response->getHeaders()['Link']);
	}//end testAvailableActionsIsDeprecatedTowardsTheActionsList()

	/**
	 * R08 / F03 contract: availableActions also surfaces 403 on denial.
	 *
	 * @return void
	 */
	public function testAvailableActionsReturnsForbiddenOnPermissionDenied(): void {
		$this->engine->method('availableActions')->willThrowException(
			new NotAuthorizedException(message: 'You do not have permission to read object "obj-1".')
		);

		$response = $this->controller->availableActions('obj-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$body = $response->getData();
		$this->assertIsArray($body);
		$this->assertSame(
			'You do not have permission to read object "obj-1".',
			$body['error'] ?? null
		);
	}//end testAvailableActionsReturnsForbiddenOnPermissionDenied()

	/**
	 * availableActions RuntimeException (missing object) → 404, distinct
	 * from the 403 path above.
	 *
	 * @return void
	 */
	public function testAvailableActionsReturns404OnMissingObject(): void {
		$this->engine->method('availableActions')->willThrowException(
			new RuntimeException('Object "obj-1" not found.')
		);

		$response = $this->controller->availableActions('obj-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAvailableActionsReturns404OnMissingObject()

	/**
	 * A provider-mode lifecycle that cannot be read answers 502, and the
	 * status is what carries the meaning: a client reads 404 as "no
	 * lifecycle" and an empty action list as "no moves from here", so
	 * neither of those may stand in for "could not read". Distinct from the
	 * 403 and 404 cases above, which are unchanged.
	 *
	 * @return void
	 */
	public function testAvailableActionsReturns502WhenTheProviderCannotAnswer(): void {
		$this->engine->method('availableActions')->willThrowException(
			new LifecycleProviderException(
				'Lifecycle provider "OCA\\Dossiq\\Lifecycle\\CaseActionProvider" is not registered.'
			)
		);

		$response = $this->controller->availableActions('obj-1');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$body = $response->getData();
		$this->assertIsArray($body);
		$this->assertArrayNotHasKey('actions', $body);
		$this->assertStringContainsString('is not registered', (string)($body['error'] ?? ''));
	}//end testAvailableActionsReturns502WhenTheProviderCannotAnswer()
	/**
	 * Characterisation: every engine failure maps to its own status and exact body.
	 *
	 * @return void
	 */
	public function testTransitionMapsEachEngineFailureToItsAnswer(): void {
		$cases = [
			[new InvalidTransitionInputException('bad input', ['x']), Http::STATUS_BAD_REQUEST, ['error' => 'bad input', 'fields' => ['x']]],
			[new NotAuthorizedException(message: 'no'), Http::STATUS_FORBIDDEN, ['error' => 'no']],
			[new HookStoppedException('stopped'), Http::STATUS_UNPROCESSABLE_ENTITY, ['error' => 'stopped']],
			[new LifecycleSubjectNotFoundException('gone'), Http::STATUS_NOT_FOUND, ['error' => 'gone']],
			[new LifecycleProviderException('upstream'), Http::STATUS_BAD_GATEWAY, ['error' => 'upstream']],
			[new RuntimeException('refused'), Http::STATUS_UNPROCESSABLE_ENTITY, ['error' => 'refused']],
		];
		$this->stubParams(['action' => 'open']);
		$current = null;
		$this->engine->method('transition')->willReturnCallback(
			static function () use (&$current) {
				throw $current;
			}
		);

		foreach ($cases as [$exception, $status, $body]) {
			$current = $exception;
			$response = $this->controller->transition('obj-1');
			$this->assertSame($status, $response->getStatus(), get_class($exception));
			$this->assertSame($body, $response->getData(), get_class($exception));
		}
	}//end testTransitionMapsEachEngineFailureToItsAnswer()

	/**
	 * Characterisation: an exception outside the mapped set is not swallowed.
	 *
	 * @return void
	 */
	public function testTransitionLetsAnUnmappedExceptionThrough(): void {
		$this->stubParams(['action' => 'open']);
		$this->engine->method('transition')->willThrowException(new \LogicException('bug'));

		$this->expectException(\LogicException::class);
		$this->controller->transition('obj-1');
	}//end testTransitionLetsAnUnmappedExceptionThrough()

	/**
	 * Characterisation: the two request refusals answer exact bodies, without calling the engine.
	 *
	 * @return void
	 */
	public function testTransitionRefusesMalformedRequestsExactly(): void {
		$this->engine->expects($this->never())->method('transition');
		$this->stubParams(['action' => 'open', 'data' => 'text']);
		$response = $this->controller->transition('obj-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Field "data" must be an object of input values.'], $response->getData());
	}//end testTransitionRefusesMalformedRequestsExactly()

	/**
	 * Characterisation: a missing action is refused with its exact body.
	 *
	 * @return void
	 */
	public function testTransitionRefusesAMissingActionExactly(): void {
		$this->engine->expects($this->never())->method('transition');
		$this->stubParams(['data' => 'text']);
		$response = $this->controller->transition('obj-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Missing required field "action".'], $response->getData());
	}//end testTransitionRefusesAMissingActionExactly()
	/**
	 * The action list's refusals keep their three statuses: 403 for a caller who may not see the moves,
	 * 502 for a provider that could not answer (matched before the RuntimeException it extends), 404 otherwise.
	 *
	 * @return void
	 */
	public function testTheActionListRefusalsKeepTheirStatuses(): void {
		$cases = [
			[new NotAuthorizedException('no'), Http::STATUS_FORBIDDEN],
			[new LifecycleProviderException('provider down'), Http::STATUS_BAD_GATEWAY],
			[new RuntimeException('no lifecycle'), Http::STATUS_NOT_FOUND],
		];
		$respond = new \ReflectionMethod(TransitionController::class, 'availableActionsResponse');

		foreach ($cases as [$error, $status]) {
			$engine = $this->createMock(TransitionEngine::class);
			$engine->method('availableActions')->willThrowException($error);
			$controller = new TransitionController($this->createMock(IRequest::class), $engine);

			$response = $respond->invoke($controller, 'obj-1');

			$this->assertSame($status, $response->getStatus(), $error::class);
			$this->assertSame(['error' => $error->getMessage()], $response->getData());
		}
	}//end testTheActionListRefusalsKeepTheirStatuses()
}//end class
