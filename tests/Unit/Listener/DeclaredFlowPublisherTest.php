<?php

/**
 * Unit tests for DeclaredFlowPublisher.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Listener\DeclaredFlowPublisher;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DeclaredFlowPublisher: publishing an imported flow's first version and a shipped update.
 */
class DeclaredFlowPublisherTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The version service.
	 *
	 * @var FlowVersionServiceInterface&MockObject
	 */
	private FlowVersionServiceInterface&MockObject $versions;

	/**
	 * The flow being published.
	 *
	 * @var Flow
	 */
	private Flow $flow;

	/**
	 * Mock the logger and the version service; make a flow.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->versions = $this->createMock(FlowVersionServiceInterface::class);
		$this->flow     = new Flow();
		$this->flow->setUuid('flow-1');
	}

	/**
	 * The publisher over a container that serves the version service.
	 *
	 * @return DeclaredFlowPublisher
	 */
	private function publisher(): DeclaredFlowPublisher {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowVersionServiceInterface::class)->willReturn($this->versions);
		return new DeclaredFlowPublisher(logger: $this->logger, container: $container);
	}

	/**
	 * Without a container nothing is published or logged.
	 *
	 * @return void
	 */
	public function testWithoutAContainerNothingHappens(): void {
		$this->logger->expects($this->never())->method($this->anything());
		$publisher = new DeclaredFlowPublisher(logger: $this->logger);
		$publisher->publishVersionOne($this->flow);
		$publisher->publishShippedUpdate($this->flow);
		$this->assertSame('flow-1', $this->flow->getUuid());
	}

	/**
	 * Version one is published through the version service, silently.
	 *
	 * @return void
	 */
	public function testVersionOneIsPublished(): void {
		$this->versions->expects($this->once())->method('publish')->with($this->flow)->willReturn(new FlowVersion());
		$this->logger->expects($this->never())->method('warning');
		$this->publisher()->publishVersionOne($this->flow);
	}

	/**
	 * A failing first publish warns that the flow stays a draft.
	 *
	 * @return void
	 */
	public function testAFailingVersionOneWarns(): void {
		$this->versions->method('publish')->willThrowException(new RuntimeException('invalid graph'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[SchemaFlowImport] Imported flow "flow-1" could not be published: invalid graph'
				. '. It exists as a draft and will not back a run until it is published.',
			$this->callback(static fn (array $context): bool => $context['flow'] === 'flow-1')
		);
		$this->publisher()->publishVersionOne($this->flow);
	}

	/**
	 * A published shipped update is logged with its version number.
	 *
	 * @return void
	 */
	public function testAShippedUpdateLogsItsVersion(): void {
		$version = new FlowVersion();
		$version->setVersion(3);
		$this->versions->expects($this->once())->method('publishShippedUpdate')->with($this->flow)->willReturn($version);
		$this->logger->expects($this->once())->method('info')
			->with('[SchemaFlowImport] Published the updated declaration of flow "flow-1" as version 3.');
		$this->publisher()->publishShippedUpdate($this->flow);
	}

	/**
	 * A shipped update that publishes nothing new logs nothing.
	 *
	 * @return void
	 */
	public function testAnUnchangedShippedUpdateLogsNothing(): void {
		$this->versions->method('publishShippedUpdate')->willReturn(null);
		$this->logger->expects($this->never())->method($this->anything());
		$this->publisher()->publishShippedUpdate($this->flow);
	}

	/**
	 * A failing shipped update warns that the previous version keeps serving.
	 *
	 * @return void
	 */
	public function testAFailingShippedUpdateWarns(): void {
		$this->versions->method('publishShippedUpdate')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[SchemaFlowImport] The updated declaration of flow "flow-1" could not be published: locked'
				. '. The previous version keeps serving.',
			$this->anything()
		);
		$this->publisher()->publishShippedUpdate($this->flow);
	}
}
