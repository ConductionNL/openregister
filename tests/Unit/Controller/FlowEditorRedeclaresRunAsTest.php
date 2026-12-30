<?php

/**
 * A new draft and a publish from the flow editor re-declare runAs for the acting user.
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
 *
 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\OpenRegisterActionAuthService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowControllerFactory;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FlowEditorRedeclaresRunAsTest extends TestCase {

	/** @var FlowService&MockObject */
	private $flows;

	/** @var FlowVersionService&MockObject */
	private $versions;

	/**
	 * The controller over mocked services and the given validator.
	 *
	 * @param FlowTriggerValidatorInterface $validator The validator under test.
	 *
	 * @return \OCA\OpenRegister\Controller\FlowController The controller.
	 */
	private function controller(FlowTriggerValidatorInterface $validator) {
		$this->flows = $this->createMock(originalClassName: FlowService::class);
		$this->versions = $this->createMock(originalClassName: FlowVersionService::class);
		$auth = $this->createMock(originalClassName: OpenRegisterActionAuthService::class);
		$auth->method('can')->willReturn(true);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		return FlowControllerFactory::create(
			'openregister',
			$this->createMock(originalClassName: IRequest::class),
			$this->createMock(originalClassName: EventCatalogService::class),
			$this->createMock(originalClassName: FlowNodeRegistry::class),
			$this->createMock(originalClassName: \OCA\OpenRegister\Db\FlowStateMapper::class),
			$this->createMock(originalClassName: FlowNodePreflight::class),
			$this->flows,
			new FlowAccess(userSession: $session, groupManager: $groups, actionAuth: $auth),
			$this->versions,
			null,
			null,
			$validator
		);
	}//end controller()

	/**
	 * A flow whose schedule trigger still carries a stale stamp.
	 *
	 * @return Flow The flow.
	 */
	private function staleFlow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setLifecycleStatus(FlowVersion::STATUS_DRAFT);
		$flow->setNodes([['id' => 'start', 'type' => 'schedule', 'config' => ['runAs' => 'admin', 'runAsDeclaredBy' => 'temp']]]);

		return $flow;
	}//end staleFlow()

	/**
	 * A validator that stamps the acting user, or strips the stamp when they are the runAs account.
	 *
	 * @param string $actor The user performing the action.
	 *
	 * @return FlowTriggerValidatorInterface The validator.
	 */
	private function stamping(string $actor): FlowTriggerValidatorInterface {
		return new class ($actor) implements FlowTriggerValidatorInterface {
			public function __construct(private string $actor) {
			}

			public function validate(Flow $flow): void {
				$nodes = $flow->getNodes();
				foreach ($nodes as $i => $node) {
					$runAs = $node['config']['runAs'];
					unset($nodes[$i]['config']['runAsDeclaredBy']);
					if ($runAs !== $this->actor) {
						$nodes[$i]['config']['runAsDeclaredBy'] = $this->actor;
					}
				}
				$flow->setNodes($nodes);
			}
		};
	}//end stamping()

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-the-runas-user-publishes
	 *
	 * @return void
	 */
	public function testThePublishedFlowCarriesNoStampWhenTheRunAsUserPublishes(): void {
		$controller = $this->controller(validator: $this->stamping(actor: 'admin'));
		$flow = $this->staleFlow();
		$this->flows->method('find')->willReturn($flow);
		$this->versions->method('publish')->willReturn(new FlowVersion());

		$controller->publish(id: 'flow-1');

		$this->assertArrayNotHasKey(key: 'runAsDeclaredBy', array: $flow->getNodes()[0]['config']);
	}//end testThePublishedFlowCarriesNoStampWhenTheRunAsUserPublishes()

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-another-user-with-a-grant-publishes
	 *
	 * @return void
	 */
	public function testAnotherUserWithAGrantBecomesTheDeclarerOnANewDraft(): void {
		$controller = $this->controller(validator: $this->stamping(actor: 'alice'));
		$flow = $this->staleFlow();
		$this->flows->method('find')->willReturn($flow);
		$this->versions->method('createDraft')->willReturn(new FlowVersion());

		$response = $controller->draft(id: 'flow-1');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: 'alice', actual: $flow->getNodes()[0]['config']['runAsDeclaredBy']);
	}//end testAnotherUserWithAGrantBecomesTheDeclarerOnANewDraft()

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-a-user-without-a-grant-cannot-keep-a-stale-stamp
	 *
	 * @return void
	 */
	public function testAPublishWithoutAGrantAnswers400AndPublishesNothing(): void {
		$validator = $this->createMock(originalClassName: FlowTriggerValidatorInterface::class);
		$validator->method('validate')->willThrowException(new InvalidArgumentException('no grant'));
		$controller = $this->controller(validator: $validator);
		$this->flows->method('find')->willReturn($this->staleFlow());
		$this->versions->expects($this->never())->method('publish');

		$response = $controller->publish(id: 'flow-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'no grant', actual: $response->getData()['error']);
	}//end testAPublishWithoutAGrantAnswers400AndPublishesNothing()

	/**
	 * @spec openspec/changes/flow-version-redeclares-runas/specs/flow-definition-versioning/spec.md#scenario-a-user-without-a-grant-cannot-keep-a-stale-stamp
	 *
	 * @return void
	 */
	public function testANewDraftWithoutAGrantAnswers400AndCreatesNothing(): void {
		$validator = $this->createMock(originalClassName: FlowTriggerValidatorInterface::class);
		$validator->method('validate')->willThrowException(new InvalidArgumentException('no grant'));
		$controller = $this->controller(validator: $validator);
		$this->flows->method('find')->willReturn($this->staleFlow());
		$this->versions->expects($this->never())->method('createDraft');

		$response = $controller->draft(id: 'flow-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
	}//end testANewDraftWithoutAGrantAnswers400AndCreatesNothing()
}//end class
