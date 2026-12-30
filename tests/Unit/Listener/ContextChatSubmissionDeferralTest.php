<?php

/**
 * ContextChatSubmissionListener deferral unit tests.
 *
 * With deferral on, the object lifecycle events enqueue a
 * ContextChatSubmissionJob entry instead of calling Context Chat in the
 * request; an opted-out schema enqueues nothing; with the kill switch off the
 * full inline path runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\BackgroundJob\IntegrationsJobHandlesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionServices;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\ContextChat\IContentManager;
use OCP\EventDispatcher\Event;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\IntegrationsJobHandlesInterface::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectDeletedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\ContextChatCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionServices::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\ContextChatTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deferral\DeferralOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry::class)]
class ContextChatSubmissionDeferralTest extends TestCase {
	private SchemaMapper&MockObject $schemaMapper;
	private PermissionHandler&MockObject $permissionHandler;
	private IContentManager&MockObject $contentManager;
	private ListenerDeferralInterface&MockObject $deferral;
	private ContextChatSubmissionListener $listener;

	protected function setUp(): void {
		parent::setUp();
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->contentManager = $this->createMock(IContentManager::class);
		$this->deferral = $this->createMock(ListenerDeferralInterface::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => $id === IContentManager::class ? $this->contentManager : null
		);

		$this->listener = new ContextChatSubmissionListener(
			new ContextChatSubmissionServices(
				new \OCA\OpenRegister\Mcp\Listener\ContextChatTargets($container, $this->createMock(IUserManager::class)),
				$this->schemaMapper,
				$this->createMock(LoggerInterface::class),
				$this->deferral,
			),
			$this->permissionHandler,
		);
	}

	private function object(string $uuid = 'obj-uuid-1', int $schemaId = 5): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema((string)$schemaId);
		$object->setOwner('alice');
		$object->setObject(['name' => 'Test Object']);

		return $object;
	}

	private function schema(bool $optedIn): Schema {
		$schema = new Schema();
		$schema->setId(5);
		if ($optedIn === true) {
			$schema->setConfiguration(['x-openregister-contextchat' => true]);
		}

		return $schema;
	}

	/**
	 * @return array<string, array{0: Event}>
	 */
	public static function events(): array {
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid-1');
		$object->setSchema('5');

		return [
			'created' => [new ObjectCreatedEvent(object: $object)],
			'updated' => [new ObjectUpdatedEvent($object, null)],
			'deleted' => [new ObjectDeletedEvent(object: $object)],
		];
	}

	#[DataProvider('events')]
	public function testEachEventEnqueuesOneEntryInsteadOfCallingContextChat(Event $event): void {
		$this->deferral->method('isDeferralEnabled')->willReturn(true);
		$this->schemaMapper->method('find')->willReturn($this->schema(optedIn: true));

		$this->deferral->expects($this->once())->method('deferEntry')->with(
			new DeferredEntry(
				jobClass: IntegrationsJobHandlesInterface::CONTEXT_CHAT_SUBMISSION,
				entry: ['uuid' => 'obj-uuid-1', 'schemaId' => '5']
			),
			new DeferralOptions(chunkSize: ListenerDeferralInterface::DEFAULT_CHUNK_SIZE, dedupeKey: 'obj-uuid-1')
		);
		$this->contentManager->expects($this->never())->method('submitContent');
		$this->contentManager->expects($this->never())->method('deleteContent');
		$this->permissionHandler->expects($this->never())->method('hasGroupPermission');

		$this->listener->handle($event);
	}

	/**
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	public function testAnOptedOutSchemaEnqueuesNothing(): void {
		$this->deferral->method('isDeferralEnabled')->willReturn(true);
		$this->schemaMapper->method('find')->willReturn($this->schema(optedIn: false));

		$this->deferral->expects($this->never())->method('deferEntry');

		$this->listener->handle(new ObjectCreatedEvent(object: $this->object()));
	}

	public function testAnObjectWithoutUuidEnqueuesNothing(): void {
		$this->deferral->method('isDeferralEnabled')->willReturn(true);
		$this->schemaMapper->method('find')->willReturn($this->schema(optedIn: true));

		$this->deferral->expects($this->never())->method('deferEntry');

		$this->listener->handle(new ObjectCreatedEvent(object: $this->object(uuid: '')));
	}

	public function testTheKillSwitchRunsTheInlinePath(): void {
		$this->deferral->method('isDeferralEnabled')->willReturn(false);
		$this->schemaMapper->method('find')->willReturn($this->schema(optedIn: true));

		$this->deferral->expects($this->never())->method('deferEntry');
		$this->contentManager->expects($this->once())
			->method('deleteContent')
			->with('openregister', 'openregister_objects', ['obj-uuid-1']);

		$this->listener->handle(new ObjectDeletedEvent(object: $this->object()));
	}

	public function testAFailingEnqueueNeverBreaksTheWrite(): void {
		$this->deferral->method('isDeferralEnabled')->willReturn(true);
		$this->schemaMapper->method('find')->willReturn($this->schema(optedIn: true));
		$this->deferral->method('deferEntry')->willThrowException(new \RuntimeException('job list down'));

		$this->listener->handle(new ObjectCreatedEvent(object: $this->object()));

		$this->addToAssertionCount(1);
	}
}
