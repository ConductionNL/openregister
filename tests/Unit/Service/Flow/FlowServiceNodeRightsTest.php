<?php

/**
 * FlowService::save() asks the node-rights guard on every caller, not only FlowController.
 *
 * The MCP tool `openregister.saveFlow` saves through FlowService::save(); a
 * step that needs a right (send-email) must be refused there for a caller who
 * lacks it, on create and on a definition change. A metadata edit of a flow
 * that already holds such a step is not authoring and still saves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDefinitionStore;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunDispatch;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeRequiresRight;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdoption::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSaveTarget::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeletionSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLifecycleGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowServicePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerDelegation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerNodeCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowDocumentSteps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowEditableFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraphDocument::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowIdentity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeRightsMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowTemplateExpressionCheck::class)]
final class FlowServiceNodeRightsTest extends TestCase {

	private const SEND_EMAIL = 'openregister.send-email';

	private Flow $flow;

	/** @var FlowMapper&MockObject */
	private FlowMapper $mapper;

	protected function setUp(): void {
		$this->flow = new Flow();
		$this->flow->setUuid('flow-1');
		$this->flow->setOwner('anja');
		$this->flow->setOrganisation('org-a');
		$this->flow->setLifecycleStatus('draft');
		$this->flow->setNodes([]);
		$this->flow->setEdges([]);

		$this->mapper = $this->createMock(FlowMapper::class);
		$this->mapper->method('findByUuid')->willReturn($this->flow);
	}//end setUp()

	private static function mailing(): array {
		return [['id' => 'mail', 'type' => self::SEND_EMAIL, 'config' => ['to' => 'a@example.org']]];
	}//end mailing()

	private function organisations(): object {
		return new class {
			public function getActiveOrganisation(): object {
				return new class {
					public function getUuid(): string {
						return 'org-a';
					}
				};
			}
		};
	}//end organisations()

	/**
	 * The service, as a signed-in user who holds the send-email right or not.
	 */
	private function service(bool $holdsSendEmail): FlowService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('callerIsAdmin')->willReturn(false);
		$access->method('groupIdsOf')->willReturn([]);
		$access->method('may')->willReturnCallback(
			static fn (IUser $who, string $right): bool => $right !== 'flow.node.send-email' || $holdsSendEmail
		);

		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRequiresRight::class]);
		$node->method('requiredRight')->willReturn('flow.node.send-email');
		$nodes = $this->createMock(FlowNodeRegistryInterface::class);
		$nodes->method('get')->willReturnCallback(
			static function (string $type) use ($node): IFlowNode {
				if ($type !== self::SEND_EMAIL) {
					throw new \InvalidArgumentException('unknown '.$type);
				}

				return $node;
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('{}');

		$services = [
			\OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface::class => $this->organisations(),
			FlowNodeRightsGuardInterface::class => new FlowNodeRightsGuard(nodes: $nodes, access: $access, appConfig: $appConfig),
			FlowNodePreflight::class => $this->createMock(FlowNodePreflight::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new \RuntimeException('not available: '.$id);
				}

				return $services[$id];
			}
		);

		return new FlowService(
			new FlowDefinitionStore($this->mapper, $this->createMock(FlowTriggerIndex::class)),
			new FlowRunDispatch($this->createMock(FlowRunService::class), $this->createMock(FlowRunAdvancer::class), new FlowRunAuthorization(access: $access)),
			new FlowDeletionSweep($this->createMock(FlowRunMapper::class), $this->createMock(FlowRunStepMapper::class), $this->createMock(FlowStateMapper::class)),
			new FlowServicePlatform($userSession, $this->createMock(LoggerInterface::class), $container)
		);
	}//end service()

	public function testCreatingAFlowWithAStepTheCallerMayNotAuthorIsRefused(): void {
		$this->mapper->expects($this->never())->method('insert');

		$this->expectException(FlowNodeRightRefused::class);
		$this->service(holdsSendEmail: false)->save(data: ['name' => 'Relay', 'nodes' => self::mailing(), 'edges' => []]);
	}//end testCreatingAFlowWithAStepTheCallerMayNotAuthorIsRefused()

	public function testAddingTheStepToAnExistingFlowIsRefused(): void {
		$this->mapper->expects($this->never())->method('update');

		$this->expectException(FlowNodeRightRefused::class);
		$this->service(holdsSendEmail: false)->save(data: ['name' => 'Intake', 'nodes' => self::mailing(), 'edges' => []], uuid: 'flow-1');
	}//end testAddingTheStepToAnExistingFlowIsRefused()

	public function testAMetadataEditOfAFlowThatAlreadyHoldsTheStepStillSaves(): void {
		$this->flow->setNodes(self::mailing());
		$this->mapper->expects($this->once())->method('update')->willReturnArgument(0);

		$saved = $this->service(holdsSendEmail: false)->save(data: ['name' => 'Renamed', 'enabled' => false], uuid: 'flow-1');

		$this->assertSame('Renamed', $saved->getName());
	}//end testAMetadataEditOfAFlowThatAlreadyHoldsTheStepStillSaves()

	public function testACallerWhoHoldsTheRightCreatesTheFlow(): void {
		$this->mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$saved = $this->service(holdsSendEmail: true)->save(data: ['name' => 'Notify', 'nodes' => self::mailing(), 'edges' => []]);

		$this->assertSame(self::SEND_EMAIL, $saved->getNodes()[0]['type']);
	}//end testACallerWhoHoldsTheRightCreatesTheFlow()
	/**
	 * A new flow is stored as draft version 1, whatever the body claims; only
	 * publishing makes a published version.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-a-new-flow-starts-as-a-draft
	 */
	public function testANewFlowIsStoredAsDraftVersionOne(): void {
		$inserted = null;
		$this->mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (\OCA\OpenRegister\Db\Flow $flow) use (&$inserted): \OCA\OpenRegister\Db\Flow {
				$inserted = ['status' => $flow->getLifecycleStatus(), 'version' => $flow->getVersion()];
				return $flow;
			}
		);

		$this->service(holdsSendEmail: true)->save(data: ['name' => 'Intake', 'lifecycleStatus' => 'published', 'version' => 7, 'nodes' => [], 'edges' => []]);

		$this->assertSame(['status' => 'draft', 'version' => 1], $inserted);
	}//end testANewFlowIsStoredAsDraftVersionOne()
}//end class
