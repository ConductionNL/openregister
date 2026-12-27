<?php

/**
 * The entity readers other apps register: collection, refusal and failure handling.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowEntityReaders;
use OCA\OpenRegister\Service\Flow\FlowEntityReadRequest;
use OCA\OpenRegister\Service\Flow\RegisterFlowEntityReadersEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class FlowEntityReadersTest extends TestCase {

	/**
	 * Readers registered by a listener, as entity type => reader.
	 *
	 * @param array<string, callable> $readers The readers.
	 *
	 * @return FlowEntityReaders The collector.
	 */
	private function readers(array $readers, ?LoggerInterface $logger = null): FlowEntityReaders {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($readers): void {
				foreach ($readers as $type => $reader) {
					$event->registerReader($type, $reader);
				}
			}
		);

		return new FlowEntityReaders($events, $logger ?? $this->createMock(LoggerInterface::class));
	}

	private static function request(string $type, string $reference = 'r'): FlowEntityReadRequest {
		return new FlowEntityReadRequest(entityType: $type, reference: $reference, actor: '');
	}

	public function testReadersAreCollectedOnceAndMalformedTypesRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$readers = $this->readers(['b.thing' => static fn (): ?array => null, 'a.source' => static fn (): array => ['ok' => true], 'nodot' => static fn (): ?array => null], $logger);

		$this->assertSame(['a.source', 'b.thing'], $readers->types());
		$this->assertSame(['ok' => true], $readers->read(self::request('a.source')));
	}

	public function testTheFirstRegistrationOfATypeWins(): void {
		$event = new RegisterFlowEntityReadersEvent();
		$event->registerReader('a.source', static fn (): array => ['first' => true]);
		$event->registerReader('a.source', static fn (): array => ['second' => true]);

		$this->assertSame(['first' => true], ($event->getReaders()['a.source'])());
	}

	public function testAFailingReaderFailsTheReadWithItsReason(): void {
		$readers = $this->readers(['a.source' => static function (): array {
			throw new \LogicException('backend down');
		}]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Reading a.source "r" failed: backend down');
		$readers->read(self::request('a.source'));
	}

	public function testAReaderAnsweringSomethingElseThanAStateFailsTheRead(): void {
		$readers = $this->readers(['a.source' => static fn (): string => 'yes']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('answered string');
		$readers->read(self::request('a.source'));
	}

	public function testAListenerThatThrowsLeavesNoReaders(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willThrowException(new \RuntimeException('broken listener'));

		$this->assertSame([], (new FlowEntityReaders($events, $this->createMock(LoggerInterface::class)))->types());
	}
}
