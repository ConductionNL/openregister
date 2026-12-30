<?php

declare(strict_types=1);

/**
 * ContextChatSubmissionListener unit tests (context-chat-provider).
 *
 * Proves the submission listener only calls `IContentManager::submitContent()`
 * for objects whose schema opted in via `x-openregister-contextchat` AND that
 * satisfy the publication predicate (implemented as "the `public` group would
 * be granted `read`" — the living equivalent of the removed
 * `@self.published`/`@self.depublished` metadata, see
 * `openspec/specs/deprecate-published-metadata/spec.md`), and that deletion
 * always issues a removal call once the schema is opted in.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\ContextChat\ContentItem;
use OCP\ContextChat\IContentManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionServices;

#[CoversClass(\OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectDeletedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\ContextChatCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionServices::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\ContextChatTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
class ContextChatSubmissionListenerTest extends TestCase {
	private SchemaMapper $schemaMapper;

	private PermissionHandler $permissionHandler;

	private IContentManager $contentManager;

	private IUserManager $userManager;

	private ContextChatSubmissionListener $listener;

	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->contentManager = $this->createMock(IContentManager::class);
		$this->userManager = $this->createMock(IUserManager::class);

		// The listener no longer takes IContentManager directly — it resolves
		// it from the container at call time, because a constructor typehint on
		// an `OCP\ContextChat` type is fatal on NC 28-32, where that namespace
		// does not exist, and this listener is resolved on EVERY object write.
		// The container stands in so every behavioural assertion below is
		// unchanged: they still observe the same mock.
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => $id === IContentManager::class ? $this->contentManager : null
		);

		$this->listener = new ContextChatSubmissionListener(
			new ContextChatSubmissionServices(
				new \OCA\OpenRegister\Mcp\Listener\ContextChatTargets($container, $this->userManager),
				$this->schemaMapper,
				$this->createMock(LoggerInterface::class),
			),
			$this->permissionHandler,
		);
	}

	/**
	 * Build an object fixture belonging to the given schema id.
	 */
	private function makeObject(int $schemaId, array $data = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid-1');
		$object->setRegister('1');
		$object->setSchema((string)$schemaId);
		$object->setOwner('alice');
		$object->setObject($data + ['name' => 'Test Object', 'summary' => 'A test object']);

		return $object;
	}

	private function optedInSchema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setConfiguration(['x-openregister-contextchat' => true]);

		return $schema;
	}

	private function optedOutSchema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	/**
	 * 6.3: a schema without the opt-in flag never submits, regardless of
	 * publication state.
	 */
	public function testOptedOutSchemaNeverSubmits(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedOutSchema(1));
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);

		$this->contentManager->expects($this->never())->method('submitContent');

		$result = $this->listener->submitIfEligible($this->makeObject(1));
		$this->assertFalse($result);
	}

	/**
	 * 6.3/6.4: an opted-in schema with a publicly-readable object submits.
	 */
	public function testOptedInAndPublicSchemaSubmits(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(2));
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn(['alice', 'bob']);

		$captured = null;
		$this->contentManager->expects($this->once())
			->method('submitContent')
			->with(
				$this->equalTo('openregister'),
				$this->callback(function (array $items) use (&$captured) {
					$captured = $items[0];
					return true;
				})
			);

		$result = $this->listener->submitIfEligible($this->makeObject(2));

		$this->assertTrue($result);
		$this->assertInstanceOf(ContentItem::class, $captured);
		$this->assertSame('obj-uuid-1', $captured->itemId);
		$this->assertSame('openregister_objects', $captured->providerId);
		$this->assertSame('Test Object', $captured->title);
		$this->assertStringContainsString('name: Test Object', $captured->content);
		$this->assertSame(['alice', 'bob'], $captured->users);
	}

	/**
	 * The public-read question is asked on the record's metadata, not on an `@self` in its data.
	 */
	public function testThePublicReadQuestionCarriesTheRecordsMetadata(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(2));
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => [['group' => 'public', 'match' => ['_owner' => 'alice']]]]);
		$this->permissionHandler->expects($this->once())
			->method('hasGroupPermission')
			->with(
				$this->callback(
					static fn (GroupRuleRequest $request): bool => $request->groupId === 'public'
						&& $request->action === 'read'
						&& $request->userId === null
						&& $request->userGroup === null
						&& $request->objectOwner === null
						&& ($request->objectData['@self']['owner'] ?? null) === 'alice'
						&& ($request->objectData['@self']['schema'] ?? null) === '2'
						&& array_key_exists('_owner', $request->objectData) === false
				)
			)
			->willReturn(false);

		$object = $this->makeObject(2, ['@self' => ['owner' => 'mallory'], '_owner' => 'mallory']);

		$this->assertFalse($this->listener->submitIfEligible($object));
	}

	/**
	 * 6.4: an opted-in schema whose object is NOT publicly readable never submits.
	 */
	public function testOptedInButUnpublishedNeverSubmits(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(3));
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['admin']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(false);

		$this->contentManager->expects($this->never())->method('submitContent');

		$result = $this->listener->submitIfEligible($this->makeObject(3));
		$this->assertFalse($result);
	}

	/**
	 * 6.4: an update that makes a previously-published object no longer
	 * published REMOVES it rather than resubmitting.
	 */
	public function testDepublishedUpdateRemovesRatherThanResubmits(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(4));
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['admin']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(false);

		$this->contentManager->expects($this->never())->method('submitContent');
		$this->contentManager->expects($this->once())
			->method('deleteContent')
			->with('openregister', 'openregister_objects', ['obj-uuid-1']);

		$result = $this->listener->handle(
			new ObjectUpdatedEvent(newObject: $this->makeObject(4), oldObject: $this->makeObject(4))
		);

		$this->assertNull($result);
	}

	/**
	 * 6.2: `ObjectCreatedEvent` on an eligible object submits via `handle()`.
	 */
	public function testObjectCreatedEventSubmits(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(5));
		$this->permissionHandler->method('resolveAuthorization')->willReturn(null);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn(['alice']);

		$this->contentManager->expects($this->once())->method('submitContent');

		$this->listener->handle(new ObjectCreatedEvent(object: $this->makeObject(5)));
	}

	/**
	 * An event that is no object lifecycle event is ignored: no schema lookup,
	 * no submission, no removal.
	 */
	public function testAForeignEventIsIgnored(): void {
		$this->schemaMapper->expects($this->never())->method('find');
		$this->contentManager->expects($this->never())->method('deleteContent');
		$this->contentManager->expects($this->never())->method('submitContent');

		$this->listener->handle(new \OCP\EventDispatcher\Event());
	}

	/**
	 * 6.5: object deletion issues a content-removal call once the schema is
	 * (or was) opted in, regardless of publication state at delete time.
	 */
	public function testObjectDeletedEventRemovesContent(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(6));

		$this->contentManager->expects($this->once())
			->method('deleteContent')
			->with('openregister', 'openregister_objects', ['obj-uuid-1']);
		$this->contentManager->expects($this->never())->method('submitContent');

		$this->listener->handle(new ObjectDeletedEvent(object: $this->makeObject(6)));
	}

	/**
	 * Deletion of an object on an opted-OUT schema is a no-op — nothing was
	 * ever submitted, so there is nothing to remove.
	 */
	public function testObjectDeletedEventOnOptedOutSchemaIsNoop(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedOutSchema(7));

		$this->contentManager->expects($this->never())->method('deleteContent');
		$this->contentManager->expects($this->never())->method('submitContent');

		$this->listener->handle(new ObjectDeletedEvent(object: $this->makeObject(7)));
	}

	/**
	 * Broadcast audience fallback: when the schema grants `public` read with
	 * no specific group list (getReadableByUsers() returns []), the listener
	 * falls back to every "seen" user rather than submitting an empty
	 * (access-revoking) users array.
	 */
	public function testBroadcastAudienceFallsBackToSeenUsers(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(8));
		$this->permissionHandler->method('resolveAuthorization')->willReturn([]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn([]);

		$this->userManager->method('callForSeenUsers')->willReturnCallback(function (\Closure $cb) {
			$user = $this->createMock(\OCP\IUser::class);
			$user->method('getUID')->willReturn('charlie');
			$cb($user);
		});

		$captured = null;
		$this->contentManager->expects($this->once())
			->method('submitContent')
			->with(
				$this->anything(),
				$this->callback(function (array $items) use (&$captured) {
					$captured = $items[0];
					return true;
				})
			);

		$this->listener->submitIfEligible($this->makeObject(8));

		$this->assertSame(['charlie'], $captured->users);
	}

	/**
	 * Content submission must never break the object write it observes:
	 * even a `ContentManager::submitContent()` failure is swallowed, not
	 * propagated to the create/update that triggered it.
	 */
	public function testSubmissionFailureNeverBreaksTheObjectWrite(): void {
		$this->schemaMapper->method('find')->willReturn($this->optedInSchema(9));
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn(['alice']);
		$this->contentManager->method('submitContent')->willThrowException(new \RuntimeException('context_chat down'));

		$this->listener->handle(new ObjectCreatedEvent(object: $this->makeObject(9)));

		$this->addToAssertionCount(1);
	}
}
