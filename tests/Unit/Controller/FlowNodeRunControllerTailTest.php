<?php

/**
 * Tail test for FlowNodeRunController: an anonymous caller is asked about the subject as nobody.
 *
 * Without a session the permission ask carries no user id, so only the object's
 * own permission rules can answer it; when they refuse, the run is refused 403
 * and nothing is queued.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-direct-invocation-is-authorized-against-the-subject-object
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowNodeRunController;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowPublishedGraph;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\IFlowDirectlyInvokable;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowNodeRunControllerFactory;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeCall::class)]
#[CoversClass(FlowNodeRunController::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DsarCasePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunExecution::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunGraph::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeSubjectGate::class)]
final class FlowNodeRunControllerTailTest extends TestCase {

	public function testAnAnonymousCallerIsAskedAboutAsNobodyAndRefused(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ['subject' => ['uuid' => 'obj-1', 'register' => 'cases', 'schema' => 'case']][$key] ?? $default
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$flows = $this->createMock(FlowService::class);
		$flows->method('find')->willReturn(new Flow());
		$graphs = $this->createMock(FlowPublishedGraph::class);
		$graphs->method('graphOf')->willReturn(['nodes' => [['id' => 'n1', 'type' => 'dossiq.merge-template']]]);
		$nodes = $this->createMock(FlowNodeRegistry::class);
		$nodes->method('get')->willReturn(
			new class implements IFlowNode, IFlowDirectlyInvokable {
				public function getId(): string {
					return 'dossiq.merge-template';
				}
				public function getDisplayName(): string {
					return 'Merge template';
				}
				public function getDescription(): string {
					return 'Merges a template.';
				}
				public function getIcon(): string {
					return 'icon.svg';
				}
				public function isAvailableForScope(int $scope): bool {
					return true;
				}
				public function validateConfig(array $config): void {
				}
				public function execute(FlowNodeCall $call): array {
					return $call->items;
				}
			}
		);

		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setSchema('case');
		$object->setOwner('owner-1');
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($object);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn(new Schema());

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->expects($this->once())->method('hasPermission')
			->with($this->callback(static fn (PermissionAsk $ask): bool => $ask->userId === null && $ask->objectOwner === 'owner-1'))
			->willReturn(false);

		$runner = $this->createMock(FlowRunService::class);
		$runner->expects($this->never())->method('queueRun');

		$controller = FlowNodeRunControllerFactory::create(
			appName: 'openregister',
			request: $request,
			userSession: $session,
			flows: $flows,
			publishedGraphs: $graphs,
			subjects: $this->createMock(FlowLocator::class),
			nodes: $nodes,
			runner: $runner,
			objects: $objects,
			schemas: $schemas,
			permissions: $permissions
		);

		$response = $controller->run(id: 'f1', nodeId: 'n1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}
}
