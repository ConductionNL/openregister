<?php

/**
 * Unit tests for the flow share endpoints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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

use InvalidArgumentException;
use OCA\OpenRegister\Controller\FlowShareController;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Status codes and bodies of GET/PUT /api/flows/{id}/shares and GET /api/flows/shared-with-me.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowShareControllerTest extends TestCase {

	/**
	 * A flow anja shared with bram.
	 *
	 * @return Flow
	 */
	private function flow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setOwner('anja');
		$flow->applyShares([['type' => 'user', 'id' => 'bram', 'permission' => 'run']]);

		return $flow;
	}//end flow()

	/**
	 * The controller over a service double, for a signed-in caller holding flow.read unless told otherwise.
	 *
	 * @param FlowServiceInterface $flows    The service double.
	 * @param array                $params   Request parameters.
	 * @param bool                 $signedIn Whether there is a session.
	 * @param bool                 $mayRead  Whether the caller holds flow.read.
	 *
	 * @return FlowShareController
	 */
	private function controller(FlowServiceInterface $flows, array $params = [], bool $signedIn = true, bool $mayRead = true): FlowShareController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		$access = $this->createMock(FlowAccessInterface::class);
		$access->method('currentUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);
		$access->method('may')->willReturn($mayRead);

		return new FlowShareController($request, $flows, $access);
	}//end controller()

	/**
	 * The owner reads the list; a recipient gets 403; a stranger 404; no session 401; no right 403.
	 *
	 * @return void
	 */
	public function testReadingTheShares(): void {
		$flows = $this->createMock(FlowServiceInterface::class);
		$flows->method('find')->willReturn($this->flow());
		$ok = $this->controller(flows: $flows)->shares(id: 'flow-1');
		$this->assertSame(200, $ok->getStatus());
		$this->assertSame(['id' => 'flow-1', 'owner' => 'anja', 'sharedWith' => [['type' => 'user', 'id' => 'bram', 'permission' => 'run']]], $ok->getData());

		$recipient = $this->createMock(FlowServiceInterface::class);
		$recipient->method('find')->willReturn($this->flow());
		$recipient->method('assertEditable')->willThrowException(new FlowEditRefused());
		$this->assertSame(403, $this->controller(flows: $recipient)->shares(id: 'flow-1')->getStatus());

		$stranger = $this->createMock(FlowServiceInterface::class);
		$stranger->method('find')->willThrowException(new DoesNotExistException('No such flow'));
		$this->assertSame(404, $this->controller(flows: $stranger)->shares(id: 'flow-1')->getStatus());

		$this->assertSame(401, $this->controller(flows: $flows, signedIn: false)->shares(id: 'flow-1')->getStatus());
		$this->assertSame(403, $this->controller(flows: $flows, mayRead: false)->shares(id: 'flow-1')->getStatus());
	}//end testReadingTheShares()

	/**
	 * Replacing: the body's list reaches the service; refusals map to 400, 403 and 404.
	 *
	 * @return void
	 */
	public function testReplacingTheShares(): void {
		$entries = [['type' => 'group', 'id' => 'finance', 'permission' => 'read']];
		$flows   = $this->createMock(FlowServiceInterface::class);
		$flows->expects($this->once())->method('updateShares')->with('flow-1', $entries)->willReturn($this->flow());
		$this->assertSame(200, $this->controller(flows: $flows, params: ['sharedWith' => $entries])->updateShares(id: 'flow-1')->getStatus());

		foreach ([[new InvalidArgumentException('bad'), 400], [new FlowEditRefused(), 403], [new DoesNotExistException('No such flow'), 404]] as [$exception, $status]) {
			$refusing = $this->createMock(FlowServiceInterface::class);
			$refusing->method('updateShares')->willThrowException($exception);
			$this->assertSame($status, $this->controller(flows: $refusing, params: ['sharedWith' => $entries])->updateShares(id: 'flow-1')->getStatus());
		}
	}//end testReplacingTheShares()

	/**
	 * Shared with me lists the flows without who else they are shared with.
	 *
	 * @return void
	 */
	public function testSharedWithMeHidesTheOtherRecipients(): void {
		$flows = $this->createMock(FlowServiceInterface::class);
		$flows->method('sharedWithCaller')->willReturn([$this->flow()]);

		$data = $this->controller(flows: $flows)->sharedWithMe()->getData();

		$this->assertSame('flow-1', $data['results'][0]['id']);
		$this->assertArrayNotHasKey('sharedWith', $data['results'][0]);
	}//end testSharedWithMeHidesTheOtherRecipients()
	/**
	 * Replacing the shares and listing those shared with me need a signed-in reader.
	 *
	 * @return void
	 */
	public function testReplacingAndListingNeedASignedInReader(): void {
		$flows = $this->createMock(FlowServiceInterface::class);
		$flows->expects($this->never())->method('updateShares');
		$flows->expects($this->never())->method('sharedWithCaller');

		$this->assertSame(401, $this->controller(flows: $flows, signedIn: false)->updateShares(id: 'flow-1')->getStatus());
		$this->assertSame(403, $this->controller(flows: $flows, mayRead: false)->sharedWithMe()->getStatus());
	}//end testReplacingAndListingNeedASignedInReader()
}//end class
