<?php

/**
 * FlowService: the webhook secret store taken from the container, and a document judged without a guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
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
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDefinitionStore;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunDispatch;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdoption::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSaveTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeletionSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowServicePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerDelegation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerNodeCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowEditableFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraphDocument::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowIdentity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowTemplateExpressionCheck::class)]
final class FlowServiceCoverageTest extends TestCase {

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
	 * The service over a container that holds exactly these services.
	 *
	 * @param array<string, object> $services The container's services.
	 * @param FlowMapper|null       $mapper   The flow mapper.
	 */
	private function service(array $services, ?FlowMapper $mapper = null): FlowService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$access = $this->createMock(FlowAccess::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				if (isset($services[$id]) === false) {
					throw new RuntimeException('not available: '.$id);
				}

				return $services[$id];
			}
		);

		return new FlowService(
			new FlowDefinitionStore(($mapper ?? $this->createMock(FlowMapper::class)), $this->createMock(FlowTriggerIndex::class)),
			new FlowRunDispatch($this->createMock(FlowRunService::class), $this->createMock(FlowRunAdvancer::class), new FlowRunAuthorization(access: $access)),
			new FlowDeletionSweep($this->createMock(FlowRunMapper::class), $this->createMock(FlowRunStepMapper::class), $this->createMock(FlowStateMapper::class)),
			new FlowServicePlatform($userSession, $this->createMock(LoggerInterface::class), $container)
		);
	}//end service()

	public function testWithoutAGuardANewDocumentWithATypedNodeIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The steps of this flow cannot be checked against the node rights; refusing to store it.');
		$this->service([])->assertCallerMayAuthor(document: ['nodes' => [['id' => 'a', 'type' => 'openregister.log']], 'edges' => []]);
	}//end testWithoutAGuardANewDocumentWithATypedNodeIsRefused()

	public function testWithoutAGuardAStoredDocumentWithATypedEdgeIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->service([])->assertCallerMayAuthor(
			document: ['nodes' => ['not a step', ['id' => 'x', 'type' => '  ']], 'edges' => []],
			stored: ['edges' => [['id' => 'e', 'type' => 'default']]]
		);
	}//end testWithoutAGuardAStoredDocumentWithATypedEdgeIsRefused()

	public function testWithoutAGuardADocumentWithoutTypedStepsPasses(): void {
		$service = $this->service([]);
		$service->assertCallerMayAuthor(document: ['nodes' => [['id' => 'a'], ['id' => 'b', 'type' => '']], 'edges' => ['x']], stored: null);

		$this->assertSame([], $service->issuedWebhookSecrets());
	}//end testWithoutAGuardADocumentWithoutTypedStepsPasses()

	public function testAGuardInTheContainerDecides(): void {
		$document = ['nodes' => [['id' => 'a', 'type' => 'openregister.log']], 'edges' => []];
		$stored   = ['nodes' => [], 'edges' => []];
		$guard    = $this->createMock(FlowNodeRightsGuardInterface::class);
		$guard->expects($this->once())->method('assertCallerMayAuthor')->with($document, $stored);

		$this->service([FlowNodeRightsGuardInterface::class => $guard])->assertCallerMayAuthor(document: $document, stored: $stored);
	}//end testAGuardInTheContainerDecides()

	public function testSaveStampsAndProvisionsThroughTheContainersWebhookSecrets(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$secrets = $this->createMock(FlowWebhookSecrets::class);
		$secrets->expects($this->once())->method('stamp')->with($this->isInstanceOf(Flow::class))->willReturn(['n1']);
		$secrets->expects($this->once())->method('provision')
			->with($this->isInstanceOf(Flow::class), ['n1'])
			->willReturn(['n1' => 's3cret']);

		$service = $this->service(
			[
				TenancyInterface::class => $this->organisations(),
				FlowWebhookSecrets::class => $secrets,
				FlowNodeRightsGuardInterface::class => $this->createMock(FlowNodeRightsGuardInterface::class),
			],
			$mapper
		);

		$saved = $service->save(data: ['name' => 'Hook', 'nodes' => [], 'edges' => []]);

		$this->assertSame('Hook', $saved->getName());
		$this->assertSame(['n1' => 's3cret'], $service->issuedWebhookSecrets());
	}//end testSaveStampsAndProvisionsThroughTheContainersWebhookSecrets()
}//end class
