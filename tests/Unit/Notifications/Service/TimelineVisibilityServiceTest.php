<?php

/**
 * Unit tests for TimelineVisibilityService — the internal/public decision every
 * timeline entry passes through.
 *
 * Covers the default at read time, the vocabulary, the `update` guard, the
 * enforced filter a caller cannot step around, and the audit entry a move
 * writes on the object.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityPlatform;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Tests\Support\AuditTrailEvents;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Notifications\Service\NoteVisibilityMove;

/**
 * TimelineVisibilityServiceTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class TimelineVisibilityServiceTest extends TestCase {
	/**
	 * Schema loader mock.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * RBAC verdict mock.
	 *
	 * @var PermissionHandler&MockObject
	 */
	private PermissionHandler&MockObject $permissionHandler;

	/**
	 * Audit trail mapper mock.
	 *
	 * @var ObjectAuditRecorderInterface&MockObject
	 */
	private ObjectAuditRecorderInterface&MockObject $auditTrailMapper;

	/**
	 * User session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Service under test.
	 *
	 * @var TimelineVisibilityService
	 */
	private TimelineVisibilityService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->auditTrailMapper = $this->createMock(ObjectAuditRecorderInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new TimelineVisibilityService(
			new TimelineVisibilityPlatform($this->schemaMapper, $this->userSession, $this->logger),
			$this->permissionHandler,
			$this->auditTrailMapper
		);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid');
		$object->setSchema('3');
		return $object;
	}

	private function signIn(string $uid = 'handler'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}

	private function allowUpdate(bool $allowed): void {
		// The schema is read without RBAC or multitenancy: the permission check itself decides.
		$this->schemaMapper->method('find')->with($this->anything(), $this->anything(), false, false)->willReturn(new Schema());
		$this->permissionHandler->method('hasPermission')->willReturn($allowed);
	}

	public function testAbsentValueIsInternal(): void {
		$this->assertSame(TimelineVisibilityService::INTERNAL, $this->service->normalise(null));
	}

	public function testAnythingOutsideTheVocabularyIsInternal(): void {
		$this->assertSame(TimelineVisibilityService::INTERNAL, $this->service->normalise('everyone'));
		$this->assertSame(TimelineVisibilityService::INTERNAL, $this->service->normalise(''));
	}

	public function testPublicIsRecognisedWhateverItsCasing(): void {
		$this->assertSame(TimelineVisibilityService::PUBLIC_ENTRY, $this->service->normalise('Public'));
		$this->assertSame(TimelineVisibilityService::PUBLIC_ENTRY, $this->service->normalise(' public '));
	}

	public function testOnlyTheTwoValuesAreKnown(): void {
		$this->assertTrue($this->service->isKnownValue('internal'));
		$this->assertTrue($this->service->isKnownValue('public'));
		$this->assertFalse($this->service->isKnownValue('intern'));
		$this->assertFalse($this->service->isKnownValue(null));
	}

	public function testMayManageFollowsUpdateOnTheObject(): void {
		$this->signIn();
		$this->allowUpdate(true);

		$this->assertTrue($this->service->mayManage($this->object()));
	}

	public function testMayManageIsFalseForAReader(): void {
		$this->signIn('reader');
		$this->allowUpdate(false);

		$this->assertFalse($this->service->mayManage($this->object()));
	}

	public function testMayManageIsFalseWithoutAnObject(): void {
		$this->assertFalse($this->service->mayManage(null));
	}

	public function testAnUnresolvableSchemaRefuses(): void {
		$this->signIn();
		$this->schemaMapper->method('find')->willThrowException(new \RuntimeException('gone'));
		$this->permissionHandler->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->service->mayManage($this->object()));
	}

	public function testAnUnresolvableSchemaIsLoggedWithTheObjectAndTheRefusedAction(): void {
		$this->signIn();
		$this->schemaMapper->method('find')->willThrowException(new \RuntimeException('gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->logicalAnd($this->stringContains('obj-uuid'), $this->stringContains('refusing manage'))
		);

		$this->assertFalse($this->service->mayManageObject($this->object()));
	}

	public function testTheAskCarriesTheSignedInUserTheActionAndTheObject(): void {
		$this->signIn('handler');
		$object = $this->object();
		$object->setOwner('author');
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->permissionHandler->expects($this->once())->method('hasPermission')
			->with($this->callback(static fn ($ask): bool => $ask->userId === 'handler'
				&& $ask->objectOwner === 'author' && $ask->action === 'update' && $ask->object === $object))
			->willReturn(true);

		$this->assertTrue($this->service->mayManage($object));
	}

	public function testAnAnonymousCallerIsAskedForWithoutAUserId(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->permissionHandler->expects($this->once())->method('hasPermission')
			->with($this->callback(static fn ($ask): bool => $ask->userId === null))
			->willReturn(false);

		$this->assertFalse($this->service->mayManage($this->object()));
	}

	public function testAReaderIsServedThePublicViewWithoutAskingForIt(): void {
		$this->signIn('reader');
		$this->allowUpdate(false);

		$this->assertSame(
			TimelineVisibilityService::PUBLIC_ENTRY,
			$this->service->effectiveFilter($this->object(), null)
		);
	}

	public function testAReaderCannotAskForTheInternalView(): void {
		$this->signIn('reader');
		$this->allowUpdate(false);

		$this->assertSame(
			TimelineVisibilityService::PUBLIC_ENTRY,
			$this->service->effectiveFilter($this->object(), 'internal')
		);
	}

	public function testAHandlerWithoutAFilterSeesEverything(): void {
		$this->signIn();
		$this->allowUpdate(true);

		$this->assertNull($this->service->effectiveFilter($this->object(), null));
	}

	public function testAHandlerGetsTheFilterItAskedFor(): void {
		$this->signIn();
		$this->allowUpdate(true);

		$this->assertSame(
			TimelineVisibilityService::PUBLIC_ENTRY,
			$this->service->effectiveFilter($this->object(), 'public')
		);
	}

	public function testANonsenseFilterIsNoFilterForAHandler(): void {
		$this->signIn();
		$this->allowUpdate(true);

		$this->assertNull($this->service->effectiveFilter($this->object(), 'everyone'));
	}

	public function testFilterRowsKeepsOnlyTheAskedForSide(): void {
		$rows = [
			['id' => 1, 'visibility' => 'internal'],
			['id' => 2, 'visibility' => 'public'],
			['id' => 3],
		];

		$public = $this->service->filterRows($rows, 'public');
		$this->assertCount(1, $public);
		$this->assertSame(2, $public[0]['id']);

		$internal = $this->service->filterRows($rows, 'internal');
		$this->assertCount(2, $internal);
		$this->assertSame([1, 3], array_column($internal, 'id'));
	}

	public function testFilterRowsReadsAnUndeclaredOrOddRowAsInternal(): void {
		$rows = [
			'not a row',
			['id' => 1, 'visibility' => ['public']],
			['id' => 2, 'visibility' => 'PUBLIC'],
			['id' => 3, 'visibility' => null],
			['id' => 4, 'visibility' => 7],
		];

		$this->assertSame([['id' => 2, 'visibility' => 'PUBLIC']], $this->service->filterRows($rows, 'Public'));
		$this->assertSame(
			['not a row', ['id' => 1, 'visibility' => ['public']], ['id' => 3, 'visibility' => null], ['id' => 4, 'visibility' => 7]],
			$this->service->filterRows($rows, 'internal')
		);
	}

	public function testFilterRowsWithoutAFilterReturnsEverything(): void {
		$rows = [['id' => 1], ['id' => 2, 'visibility' => 'public']];

		$this->assertSame($rows, $this->service->filterRows($rows, null));
	}

	public function testOnlyTheTimelineLeavesAreFiltered(): void {
		$this->assertTrue($this->service->isTimelineIntegration('notes'));
		$this->assertTrue($this->service->isTimelineIntegration('activity'));
		$this->assertFalse($this->service->isTimelineIntegration('files'));
		$this->assertFalse($this->service->isTimelineIntegration('deck'));
	}

	public function testMakingANotePublicIsAudited(): void {
		$object = $this->object();
		$this->auditTrailMapper->expects($this->once())
			->method('writeObjectEvent')
			->with(AuditTrailEvents::matching([
				$object,
				TimelineVisibilityService::AUDIT_ACTION,
				['noteId' => 42, 'from' => 'internal', 'to' => 'public']
			]));

		$this->assertTrue($this->service->auditNoteMove(object: $object, move: new NoteVisibilityMove(noteId: 42, from: 'internal', to: 'public')));
	}

	public function testAFlagThatDidNotMoveWritesNothing(): void {
		$this->auditTrailMapper->expects($this->never())->method('writeObjectEvent');

		$this->assertFalse(
			$this->service->auditNoteMove(object: $this->object(), move: new NoteVisibilityMove(noteId: 42, from: 'internal', to: 'internal'))
		);
	}

	public function testALostAuditEntryIsLoggedRatherThanThrown(): void {
		$this->auditTrailMapper->method('writeObjectEvent')
			->willThrowException(new \RuntimeException('trail unavailable'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Visibility of note 42 moved from internal to public'));

		$this->assertFalse(
			$this->service->auditNoteMove(object: $this->object(), move: new NoteVisibilityMove(noteId: 42, from: 'internal', to: 'public'))
		);
	}

	public function testATimelineEventIsWrittenOnTheObjectsTrail(): void {
		$object = $this->object();
		$this->auditTrailMapper->expects($this->once())
			->method('writeObjectEvent')
			->with(AuditTrailEvents::matching([$object, 'timeline.entry.withdrawn', ['entry' => 'entry-1', 'reason' => 'wrongly filed']]));

		$this->assertTrue($this->service->auditTimelineEvent(event: new ObjectAuditEntry(object: $object, action: 'timeline.entry.withdrawn', context: ['entry' => 'entry-1', 'reason' => 'wrongly filed'])));
	}

	public function testALostTimelineEventIsLoggedRatherThanThrown(): void {
		$this->auditTrailMapper->method('writeObjectEvent')
			->willThrowException(new \RuntimeException('trail unavailable'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse($this->service->auditTimelineEvent(event: new ObjectAuditEntry(object: $this->object(), action: 'timeline.entry.withdrawn', context: [])));
	}
}
