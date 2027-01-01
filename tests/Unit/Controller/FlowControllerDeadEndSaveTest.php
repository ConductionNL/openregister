<?php

/**
 * Saving a flow with a dead end stores it and warns, naming the node.
 *
 * A half-wired graph is the normal state of one being authored, so the save
 * succeeds; the refusal comes at run time. The author must still see which
 * node goes nowhere, in the save's own answer.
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
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowControllerFactory;
use OCP\App\IAppManager;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The save path of a flow with a dead end, through the real preflight.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FlowController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeTypes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodePreflight::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
class FlowControllerDeadEndSaveTest extends TestCase {

	/**
	 * A flow whose `review` node has no outgoing edge and is not an exit node.
	 */
	private const DEAD_END_FLOW = [
		'name'  => 'Beoordeling',
		'nodes' => [
			['id' => 'start', 'type' => 'openregister.set-fields'],
			['id' => 'review', 'type' => 'openregister.set-fields'],
		],
		'edges' => [['id' => 'e1', 'from' => 'start', 'to' => 'review']],
	];

	/**
	 * The controller over a real preflight, with the store answering what it was given.
	 *
	 * @param array      $body   The posted flow.
	 * @param FlowService $flows The flow store.
	 *
	 * @return FlowController
	 */
	private function controller(array $body, FlowService $flows): FlowController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($body);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('planner');

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('may')->willReturn(true);
		$access->method('callerIsAdmin')->willReturn(false);

		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($this->createMock(IFlowNode::class));
		$registry->method('isEnd')->willReturn(false);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);

		return FlowControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(EventCatalogService::class),
			$this->createMock(FlowNodeRegistry::class),
			$this->createMock(FlowStateMapper::class),
			new FlowNodePreflight($registry, $appManager, $this->createMock(LoggerInterface::class)),
			$flows,
			$access,
			$this->createMock(FlowVersionService::class),
			$this->createMock(FlowNodeRightsGuardInterface::class)
		);
	}//end controller()

	/**
	 * The stored copy of a posted flow.
	 *
	 * @param array $body The posted flow.
	 *
	 * @return Flow
	 */
	private function stored(array $body): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName($body['name']);
		$flow->setNodes($body['nodes']);
		$flow->setEdges($body['edges']);
		return $flow;
	}//end stored()

	/**
	 * The dead-end warnings of a save's answer, by node id.
	 *
	 * @param array $data The response body.
	 *
	 * @return array<int, string>
	 */
	private function deadEnds(array $data): array {
		$ids = [];
		foreach ($data['warnings'] as $warning) {
			if (($warning['reason'] ?? '') === FlowNodePreflight::REASON_DEAD_END) {
				$ids[] = $warning['step'];
			}
		}

		return $ids;
	}//end deadEnds()

	/**
	 * The flow is stored (201) and the answer carries a warning naming `review`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md#scenario-a-dead-end-is-a-warning-when-saving
	 */
	public function testADeadEndIsStoredAndTheAnswerWarnsNamingTheNode(): void {
		$flows = $this->createMock(FlowService::class);
		$flows->expects($this->once())->method('save')->willReturn($this->stored(self::DEAD_END_FLOW));

		$response = $this->controller(body: self::DEAD_END_FLOW, flows: $flows)->create();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('flow-1', $response->getData()['uuid']);
		$this->assertSame(['review'], $this->deadEnds($response->getData()));
	}//end testADeadEndIsStoredAndTheAnswerWarnsNamingTheNode()

	/**
	 * The positive control: the same flow with `review` marked as an exit saves without a warning.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md#scenario-a-dead-end-is-a-warning-when-saving
	 */
	public function testAnExitNodeSavesWithoutADeadEndWarning(): void {
		$body             = self::DEAD_END_FLOW;
		$body['nodes'][1] = ['id' => 'review', 'type' => 'openregister.set-fields', 'exit' => true];

		$flows = $this->createMock(FlowService::class);
		$flows->method('save')->willReturn($this->stored($body));

		$response = $this->controller(body: $body, flows: $flows)->create();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame([], $this->deadEnds($response->getData()));
	}//end testAnExitNodeSavesWithoutADeadEndWarning()
}//end class
