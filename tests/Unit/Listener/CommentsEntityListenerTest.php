<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Listener\CommentsEntityListener;
use OCA\OpenRegister\Service\CommentsCollectionCatalog;
use OCP\Comments\CommentsEntityEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CommentsEntityListenerTest extends TestCase {
	private CommentsEntityListener $listener;
	private MagicMapper&MockObject $objectMapper;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->listener = new CommentsEntityListener(
			$this->objectMapper,
			$this->logger,
			$this->createMock(CommentsCollectionCatalog::class),
		);
	}

	public function testEarlyReturnForNonCommentsEntityEvent(): void {
		$this->expectNotToPerformAssertions();

		$event = $this->createMock(Event::class);
		$this->listener->handle($event);
	}

	public function testRegistersOpenregisterEntityCollection(): void {
		$event = $this->createMock(CommentsEntityEvent::class);

		$event->expects($this->once())
			->method('addEntityCollection')
			->with(
				'openregister',
				$this->isInstanceOf(\Closure::class)
			);

		$this->listener->handle($event);
	}
}
