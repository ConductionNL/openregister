<?php

/**
 * WebhookMappingRunner applies a webhook's mapping to an event and falls back to the raw payload on any failure.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Webhook\WebhookMappingRunner;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookStores;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(WebhookMappingRunner::class)]
#[UsesClass(WebhookStores::class)]
#[UsesClass(WebhookDelivery::class)]
#[UsesClass(WebhookEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookMappingRunnerTest extends TestCase {

	private MappingMapperInterface&MockObject $mappingMapper;

	private MappingService&MockObject $mappingService;

	private LoggerInterface&MockObject $logger;

	private WebhookMappingRunner $runner;

	protected function setUp(): void {
		parent::setUp();
		$this->mappingMapper = $this->createMock(type: MappingMapperInterface::class);
		$this->mappingService = $this->createMock(type: MappingService::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
		$stores = new WebhookStores(
			webhookMapper: $this->createMock(type: WebhookMapperInterface::class),
			webhookLogMapper: $this->createMock(type: WebhookLogMapperInterface::class),
			mappingMapper: $this->mappingMapper,
			mappingService: $this->mappingService
		);
		$this->runner = new WebhookMappingRunner(stores: $stores, logger: $this->logger);
	}

	private function delivery(): WebhookDelivery {
		$webhook = new Webhook();
		$webhook->setId(11);

		return new WebhookDelivery(webhook: $webhook, event: new WebhookEvent(name: 'OCA\\OpenRegister\\Event\\ObjectCreatedEvent', payload: ['id' => 7]));
	}

	private function mapping(): Mapping {
		$mapping = new Mapping();
		$mapping->setId(5);
		$mapping->setName('Orders to CRM');

		return $mapping;
	}

	public function testTheMappingRunsOnThePayloadWithTheShortEventNameAndATimestamp(): void {
		$mapping = $this->mapping();
		$this->mappingMapper->method('find')->with(5)->willReturn($mapping);
		$seen = [];
		$this->mappingService->expects($this->once())->method('executeMapping')->willReturnCallback(
			function (Mapping $given, array $input) use (&$seen, $mapping): array {
				$this->assertSame(expected: $mapping, actual: $given);
				$seen = $input;

				return ['mapped' => true];
			}
		);

		$result = $this->runner->apply(delivery: $this->delivery(), mappingId: 5);

		$this->assertSame(expected: ['mapped' => true], actual: $result);
		$this->assertSame(expected: 7, actual: $seen['id']);
		$this->assertSame(expected: 'ObjectCreatedEvent', actual: $seen['event']);
		$this->assertNotFalse(condition: strtotime($seen['timestamp']));
	}

	public function testAMissingMappingFallsBackToTheRawPayloadAndSaysSo(): void {
		$this->mappingMapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->mappingService->expects($this->never())->method('executeMapping');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'missing mapping'),
			$this->callback(callback: static fn (array $context): bool => $context['webhook_id'] === 11 && $context['mapping_id'] === 9)
		);

		$this->assertNull(actual: $this->runner->apply(delivery: $this->delivery(), mappingId: 9));
	}

	public function testAMappingThatCannotBeLoadedFallsBackAndLogsTheError(): void {
		$this->mappingMapper->method('find')->willThrowException(new \RuntimeException('database down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Failed to load mapping'),
			$this->callback(callback: static fn (array $context): bool => $context['error'] === 'database down')
		);

		$this->assertNull(actual: $this->runner->apply(delivery: $this->delivery(), mappingId: 5));
	}

	public function testAMappingThatFailsToRunFallsBackAndNamesTheMapping(): void {
		$this->mappingMapper->method('find')->willReturn($this->mapping());
		$this->mappingService->method('executeMapping')->willThrowException(new \RuntimeException('bad twig'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'transformation failed'),
			$this->callback(callback: static fn (array $context): bool => $context['mapping_name'] === 'Orders to CRM' && $context['error'] === 'bad twig' && $context['mapping_id'] === 5)
		);

		$this->assertNull(actual: $this->runner->apply(delivery: $this->delivery(), mappingId: 5));
	}
}
