<?php

/**
 * Unit tests for SourceSyncRunner.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\SourcesControllerServices;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesMappers;
use OCA\OpenRegister\Controller\Support\SourcesPlatform;
use OCA\OpenRegister\Controller\Support\SourceSyncRunner;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * A sync answers with the pipeline's summary and records its status on the source.
 */
class SourceSyncRunnerTest extends TestCase {

	/**
	 * The harvest pipeline.
	 *
	 * @var HarvestPipelineServiceInterface&MockObject
	 */
	private HarvestPipelineServiceInterface&MockObject $pipeline;

	/**
	 * The source mapper.
	 *
	 * @var SourceMapperInterface&MockObject
	 */
	private SourceMapperInterface&MockObject $sourceMapper;

	/**
	 * The runner under test.
	 *
	 * @var SourceSyncRunner
	 */
	private SourceSyncRunner $runner;

	/**
	 * Build the runner over mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->pipeline     = $this->createMock(originalClassName: HarvestPipelineServiceInterface::class);
		$this->sourceMapper = $this->createMock(originalClassName: SourceMapperInterface::class);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->runner = new SourceSyncRunner(
			services: new SourcesControllerServices(
				session: (new ReflectionClass(ControllerSession::class))->newInstanceWithoutConstructor(),
				mappers: new SourcesMappers(sourceMapper: $this->sourceMapper),
				domain: new SourcesDomain(
					fetcherRegistry: $this->createMock(originalClassName: SourceFetcherLookupInterface::class),
					pipeline: $this->pipeline,
					connectionFactory: $this->createMock(originalClassName: DbalConnectionsInterface::class),
					introspectionService: $this->createMock(originalClassName: DatabaseIntrospectionInterface::class),
					queryPreview: $this->createMock(originalClassName: QueryPreviewInterface::class)
				),
				platform: new SourcesPlatform(
					config: $this->createMock(originalClassName: IAppConfig::class),
					l10n: $l10n,
					crypto: $this->createMock(originalClassName: ICrypto::class)
				)
			)
		);
	}//end setUp()

	/**
	 * A finished run answers with its summary and stores its status and a sync date.
	 *
	 * @return void
	 */
	public function testFinishedRunAnswersWithItsSummaryAndRecordsIt(): void {
		$source = new Source();
		$this->pipeline->expects($this->once())->method('run')
			->with($this->callback(callback: static fn (HarvestRun $run): bool => $run->source === $source && $run->executionId !== ''))
			->willReturn(['status' => 'partial', 'created' => 3]);
		$this->sourceMapper->expects($this->once())->method('update')->with($source);

		$response = $this->runner->run(source: $source, fetcher: $this->createMock(originalClassName: SourceFetcherInterface::class));

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'partial', 'created' => 3], actual: $response->getData());
		$this->assertSame(expected: 'partial', actual: $source->getLastSyncStatus());
		$this->assertNotNull(actual: $source->getLastSyncDate());
	}//end testFinishedRunAnswersWithItsSummaryAndRecordsIt()

	/**
	 * A failing run answers 500 and records the source as failed.
	 *
	 * @return void
	 */
	public function testFailingRunAnswers500AndRecordsFailed(): void {
		$source = new Source();
		$this->pipeline->method('run')->willThrowException(new RuntimeException('boom'));
		$this->sourceMapper->expects($this->once())->method('update')->with($source);

		$response = $this->runner->run(source: $source, fetcher: $this->createMock(originalClassName: SourceFetcherInterface::class));

		$this->assertSame(expected: 500, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Sync failed', 'message' => 'boom'], actual: $response->getData());
		$this->assertSame(expected: 'failed', actual: $source->getLastSyncStatus());
	}//end testFailingRunAnswers500AndRecordsFailed()
}//end class
