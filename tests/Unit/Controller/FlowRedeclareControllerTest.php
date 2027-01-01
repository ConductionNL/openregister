<?php

/**
 * FlowRedeclareController: the endpoint's own answers, pinned.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The takeover endpoint answers 401, 403 and 400 itself and one result per distinct flow.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FlowRedeclareController::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowEditRefused::class)]
class FlowRedeclareControllerTest extends TestCase {

	/**
	 * The request double.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The flow service double.
	 *
	 * @var FlowServiceInterface&MockObject
	 */
	private FlowServiceInterface $flows;

	/**
	 * The takeover double.
	 *
	 * @var FlowRedeclaration&MockObject
	 */
	private FlowRedeclaration $redeclaration;

	/**
	 * The access double.
	 *
	 * @var FlowAccessInterface&MockObject
	 */
	private FlowAccessInterface $access;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request       = $this->createMock(IRequest::class);
		$this->flows         = $this->createMock(FlowServiceInterface::class);
		$this->redeclaration = $this->createMock(FlowRedeclaration::class);
		$this->access        = $this->createMock(FlowAccessInterface::class);
	}//end setUp()

	/**
	 * Build the controller over the doubles.
	 *
	 * @return FlowRedeclareController The controller.
	 */
	private function controller(): FlowRedeclareController {
		return new FlowRedeclareController(
			$this->request,
			$this->flows,
			$this->redeclaration,
			$this->access
		);
	}//end controller()

	/**
	 * Sign in a user who holds (or lacks) the flow.update right, and send `flows`.
	 *
	 * @param mixed $flows The `flows` parameter as sent.
	 * @param bool  $may   Whether the user holds the right.
	 *
	 * @return void
	 */
	private function signedInSending(mixed $flows, bool $may = true): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('caller');
		$this->access->method('currentUser')->willReturn($user);
		$this->access->method('may')->willReturn($may);
		$this->request->method('getParam')->with('flows')->willReturn($flows);
	}//end signedInSending()

	/**
	 * Nobody signed in is answered 401 and nothing is looked up.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsAnswered401(): void {
		$this->access->method('currentUser')->willReturn(null);
		$this->flows->expects($this->never())->method('find');

		$response = $this->controller()->redeclare();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testNobodySignedInIsAnswered401()

	/**
	 * A caller without flow.update is answered 403 and nothing is looked up.
	 *
	 * @return void
	 */
	public function testACallerWithoutTheRightIsAnswered403(): void {
		$this->signedInSending(flows: ['f-1'], may: false);
		$this->flows->expects($this->never())->method('find');

		$response = $this->controller()->redeclare();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertStringContainsString('flow.update', $response->getData()['error']);
	}//end testACallerWithoutTheRightIsAnswered403()

	/**
	 * A missing or empty `flows` is answered 400.
	 *
	 * @param mixed $flows The `flows` parameter as sent.
	 *
	 * @return void
	 */
	#[DataProvider('withoutFlowsProvider')]
	public function testWithoutFlowsIsAnswered400(mixed $flows): void {
		$this->signedInSending(flows: $flows);
		$this->flows->expects($this->never())->method('find');

		$response = $this->controller()->redeclare();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testWithoutFlowsIsAnswered400()

	/**
	 * What counts as no `flows`.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function withoutFlowsProvider(): array {
		return [
			'absent'     => [null],
			'empty list' => [[]],
			'a string'   => ['f-1'],
		];
	}//end withoutFlowsProvider()

	/**
	 * An entry that is not a non-empty string is answered 400, with nothing redeclared.
	 *
	 * @param mixed $flows The `flows` parameter as sent.
	 *
	 * @return void
	 */
	#[DataProvider('malformedEntriesProvider')]
	public function testAMalformedEntryIsAnswered400AndNothingIsRedeclared(mixed $flows): void {
		$this->signedInSending(flows: $flows);
		$this->flows->expects($this->never())->method('find');
		$this->redeclaration->expects($this->never())->method('redeclare');

		$response = $this->controller()->redeclare();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('non-empty string', $response->getData()['error']);
	}//end testAMalformedEntryIsAnswered400AndNothingIsRedeclared()

	/**
	 * Entries that are no flow uuid.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformedEntriesProvider(): array {
		return [
			'a nested list'     => [[['x']]],
			'an empty string'   => [['f-1', '']],
			'a number'          => [['f-1', 7]],
			'a null'            => [[null]],
		];
	}//end malformedEntriesProvider()

	/**
	 * A flow named twice is taken over once, and each flow gets its own result:
	 * ok, not-found and not-editable.
	 *
	 * @return void
	 */
	public function testEachDistinctFlowGetsItsOwnResult(): void {
		$this->signedInSending(flows: ['f-ok', 'f-ok', 'f-gone', 'f-locked']);

		$flow = new Flow();
		$this->flows->method('find')->willReturnCallback(
			static fn (string $uuid): Flow => match ($uuid) {
				'f-gone' => throw new DoesNotExistException('gone'),
				default  => $flow,
			}
		);
		$this->flows->method('assertEditable')->willReturnCallback(
			static function (Flow $given) use ($flow): void {
				static $calls = 0;
				$calls++;
				// The second flow that reaches the check is the locked one.
				if ($calls === 2) {
					throw new FlowEditRefused('Locked by its owner.');
				}
			}
		);
		$this->redeclaration->expects($this->once())->method('redeclare')
			->with($flow, 'caller')
			->willReturn(['status' => 'ok', 'reason' => null, 'detail' => null]);

		$response = $this->controller()->redeclare();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				['flow' => 'f-ok', 'status' => 'ok', 'reason' => null, 'detail' => null],
				['flow' => 'f-gone', 'status' => 'refused', 'reason' => 'not-found', 'detail' => 'No such flow.'],
				['flow' => 'f-locked', 'status' => 'refused', 'reason' => 'not-editable', 'detail' => 'Locked by its owner.'],
			],
			$response->getData()['results']
		);
	}//end testEachDistinctFlowGetsItsOwnResult()
}//end class
