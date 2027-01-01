<?php

/**
 * SourcesController: writes through SourceService (422 naming the field) and "sync now" on a flow source.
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SourcesController;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\SourcesControllerServices;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Controller\Support\SourcesMappers;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Controller\Support\SourcesPlatform;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactoryInterface;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCA\OpenRegister\Service\Flow\StoredFlowWriter;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SourceRefused;
use OCA\OpenRegister\Service\Sync\SourceService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Controller\SourcesController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcePayload::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source\SourceJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\StoredFlowWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SourceRefused::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDatabase::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDatabaseReading::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesFetching::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesHarvesting::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesWriting::class)]
class SourcesControllerHarvestFlowTest extends TestCase {

	/** @var IRequest&MockObject */
	private IRequest $request;

	/** @var SourceMapperInterface&MockObject */
	private SourceMapperInterface $mapper;

	/** @var SourceService&MockObject */
	private SourceService $service;

	/** @var FlowServiceInterface&MockObject */
	private FlowServiceInterface $flows;

	/** @var HarvestPipelineServiceInterface&MockObject */
	private HarvestPipelineServiceInterface $pipeline;

	private SourcesController $controller;

	protected function setUp(): void {
		$this->request  = $this->createMock(IRequest::class);
		$this->mapper   = $this->createMock(SourceMapperInterface::class);
		$this->service  = $this->getMockBuilder(SourceService::class)->disableOriginalConstructor()->getMock();
		$this->flows    = $this->createMock(FlowServiceInterface::class);
		$this->pipeline = $this->createMock(HarvestPipelineServiceInterface::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new SourcesController(
			$this->request,
			new SourcesControllerServices(
				session: new ControllerSession(userSession: $userSession, groupManager: $groups, logger: new NullLogger()),
				mappers: new SourcesMappers(sourceMapper: $this->mapper),
				domain: new SourcesDomain(
					harvesting: new SourcesHarvesting(
						fetching: new SourcesFetching(
							fetcherRegistry: $this->createMock(SourceFetcherLookupInterface::class),
							pipeline: $this->pipeline
						),
						writing: new SourcesWriting(
							sourceService: $this->service,
							flows: new StoredFlowWriter(
						mapper: $this->createMock(FlowMapperInterface::class),
						versions: $this->createMock(FlowVersionServiceInterface::class),
						flows: $this->flows,
						validator: $this->createMock(FlowTriggerValidatorInterface::class)
					)
						)
					),
					database: new SourcesDatabase(
						reading: new SourcesDatabaseReading(
							connectionFactory: $this->createMock(DbalConnectionFactoryInterface::class),
							introspectionService: $this->createMock(DatabaseIntrospectionServiceInterface::class)
						),
						queryPreview: $this->createMock(QueryPreviewInterface::class)
					)
				),
				platform: new SourcesPlatform(
					config: $this->createMock(IAppConfig::class),
					l10n: $l10n,
					crypto: $this->createMock(ICrypto::class)
				),
			)
		);
	}

	public function testCreateGoesThroughTheServiceAndARefusalIs422NamingTheField(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Feed', 'schedule' => '0 * * * *', '_route' => 'x']);
		$this->service->expects($this->once())->method('create')
			->with(['title' => 'Feed', 'schedule' => '0 * * * *'])
			->willThrowException(new SourceRefused(field: 'runAs', message: 'needs runAs'));
		$this->mapper->expects($this->never())->method('createFromArray');

		$response = $this->controller->create();

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'needs runAs', 'field' => 'runAs'], $response->getData());
	}

	public function testUpdateGoesThroughTheService(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Renamed', 'id' => 4]);
		$stored = new Source();
		$stored->setTitle('Renamed');
		$this->service->expects($this->once())->method('update')->with(4, ['title' => 'Renamed'])->willReturn($stored);
		$this->mapper->expects($this->never())->method('updateFromArray');

		$response = $this->controller->update(4);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Renamed', $response->getData()['title']);
	}

	public function testDestroyGoesThroughTheServiceSoTheFlowGoesToo(): void {
		$this->service->expects($this->once())->method('delete')->with(4)->willReturn(new Source());
		$this->mapper->expects($this->never())->method('delete');

		$this->assertSame([], $this->controller->destroy(4)->getData());
	}

	/**
	 * Sync now on a flow source starts its manual trigger and answers 202 with the run id.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md#scenario-manual-one-click-sync-trigger
	 *
	 * @return void
	 */
	public function testSyncNowOnAFlowSourceStartsTheManualTriggerAndReturnsTheRunId(): void {
		$source = new Source();
		$source->setFlowId('src-1');
		$this->mapper->method('find')->with(4)->willReturn($source);
		$run = new FlowRun();
		$run->setUuid('run-9');
		$this->flows->expects($this->once())->method('run')
			->with('src-1', [], [], false, Flow::TRIGGER_MANUAL)
			->willReturn($run);
		$this->pipeline->expects($this->never())->method('run');

		$response = $this->controller->syncNow(4);

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['runId' => 'run-9', 'flowId' => 'src-1'], $response->getData());
	}

	public function testSyncNowOnAFlowThatIsGoneIs404(): void {
		$source = new Source();
		$source->setFlowId('src-1');
		$this->mapper->method('find')->willReturn($source);
		$this->flows->method('run')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(404, $this->controller->syncNow(4)->getStatus());
	}

	public function testAnUpdateTheServiceRefusesIs422NamingTheField(): void {
		$this->request->method('getParams')->willReturn(['schedule' => 'not a cron']);
		$this->service->method('update')->willThrowException(new SourceRefused(field: 'schedule', message: 'not a schedule'));
		$this->mapper->expects($this->never())->method('updateFromArray');

		$response = $this->controller->update(4);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'not a schedule', 'field' => 'schedule'], $response->getData());
	}

	public function testSyncNowOnAFlowThatCannotStartIs409WithTheReason(): void {
		$source = new Source();
		$source->setFlowId('src-1');
		$this->mapper->method('find')->willReturn($source);
		$this->flows->method('run')->willThrowException(new \RuntimeException('a run is already active'));

		$response = $this->controller->syncNow(4);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('a run is already active', $response->getData()['message']);
		$this->assertArrayHasKey('error', $response->getData());
	}
}
