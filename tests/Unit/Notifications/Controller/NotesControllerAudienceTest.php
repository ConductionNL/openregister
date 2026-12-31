<?php

/**
 * NotesController::create() for a note restricted to named groups, and a reply to an unreadable note.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Notifications\Controller\NotesController;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\NotesControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The audience a note may name is checked before anything is written; so is the note it replies to.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Controller\NotesController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\AddressedObject::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NotePath::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteStep::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\NoteProjection::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteAudienceCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteCreation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteEditing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteFailures::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteObjectRoute::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteSteps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteVisibilityGuard::class)]
class NotesControllerAudienceTest extends TestCase {

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The note service.
	 *
	 * @var NoteService&MockObject
	 */
	private NoteService&MockObject $notes;

	/**
	 * The object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The visibility service.
	 *
	 * @var TimelineVisibilityService&MockObject
	 */
	private TimelineVisibilityService&MockObject $visibility;

	/**
	 * Set up the mocks for object uuid-123.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->notes = $this->createMock(NoteService::class);
		$this->objects = $this->createMock(ObjectService::class);
		$object = new ObjectEntity();
		$id = new \ReflectionProperty($object, 'id');
		$id->setValue($object, 1);
		$object->setUuid('uuid-123');
		$this->objects->method('getObject')->willReturn($object);

		$this->visibility = $this->createMock(TimelineVisibilityService::class);
		$this->visibility->method('isKnownValue')->willReturnCallback(static fn (?string $value): bool => in_array($value, ['internal', 'public'], true));
		$this->visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => self::normalised(value: $value));
		$this->visibility->method('mayManage')->willReturn(true);
	}//end setUp()

	/**
	 * The stored visibility for a requested one: public, else internal.
	 *
	 * @param string|null $value The requested visibility.
	 *
	 * @return string
	 */
	private static function normalised(?string $value): string {
		if ($value === 'public') {
			return 'public';
		}

		return 'internal';
	}//end normalised()

	/**
	 * A controller with the given audience service.
	 *
	 * @param TimelineAudience|null $audience The reader's groups, or null when none is wired.
	 *
	 * @return NotesController
	 */
	private function controller(?TimelineAudience $audience): NotesController {
		return NotesControllerFactory::create(
			$this->request,
			$this->notes,
			$this->objects,
			$this->visibility,
			$this->createMock(TimelineWriteService::class),
			$audience
		);
	}//end controller()

	/**
	 * An audience that can restrict and reads the payload as the given groups.
	 *
	 * @param array<int, string> $groups The groups the payload names.
	 *
	 * @return TimelineAudience&MockObject
	 */
	private function audience(array $groups): TimelineAudience&MockObject {
		$audience = $this->createMock(TimelineAudience::class);
		$audience->method('canRestrict')->willReturn(true);
		$audience->method('fromPayload')->willReturn($groups);
		return $audience;
	}//end audience()

	/**
	 * Create a note from the given parameters.
	 *
	 * @param array<string, mixed>  $params   The request parameters.
	 * @param TimelineAudience|null $audience The reader's groups.
	 *
	 * @return array{status: int, data: mixed}
	 */
	private function create(array $params, ?TimelineAudience $audience): array {
		$this->request->method('getParams')->willReturn($params);
		$response = $this->controller(audience: $audience)->create('reg', 'schema', 'obj-id');
		return ['status' => $response->getStatus(), 'data' => $response->getData()];
	}//end create()

	/**
	 * Without an audience service a note cannot name groups.
	 *
	 * @return void
	 */
	public function testGroupsWithoutAnAudienceServiceAreRefused(): void {
		$this->notes->expects($this->never())->method('createNote');

		$answer = $this->create(params: ['message' => 'x', 'audienceGroups' => ['g1']], audience: null);

		$this->assertSame(['status' => 400, 'data' => ['error' => 'This instance cannot restrict a note to groups']], $answer);
	}//end testGroupsWithoutAnAudienceServiceAreRefused()

	/**
	 * An instance that cannot resolve groups refuses them.
	 *
	 * @return void
	 */
	public function testAnAudienceThatCannotRestrictRefuses(): void {
		$audience = $this->createMock(TimelineAudience::class);
		$audience->method('canRestrict')->willReturn(false);
		$audience->expects($this->never())->method('fromPayload');

		$answer = $this->create(params: ['message' => 'x', 'audienceGroups' => ['g1']], audience: $audience);

		$this->assertSame(['status' => 400, 'data' => ['error' => 'This instance cannot restrict a note to groups']], $answer);
	}//end testAnAudienceThatCannotRestrictRefuses()

	/**
	 * A payload that is not a list of group ids is refused.
	 *
	 * @return void
	 */
	public function testAMalformedGroupListIsRefused(): void {
		$audience = $this->createMock(TimelineAudience::class);
		$audience->method('canRestrict')->willReturn(true);
		$audience->method('fromPayload')->willThrowException(new TimelineValidationException(['audienceGroups' => 'bad']));

		$answer = $this->create(params: ['message' => 'x', 'audienceGroups' => 'g1'], audience: $audience);

		$this->assertSame(['status' => 400, 'data' => ['error' => 'audienceGroups must be a list of group ids']], $answer);
	}//end testAMalformedGroupListIsRefused()

	/**
	 * A payload that resolves to no groups is refused as unrestrictable.
	 *
	 * @return void
	 */
	public function testAGroupListResolvingToNothingIsRefused(): void {
		$answer = $this->create(params: ['message' => 'x', 'audienceGroups' => ['  ']], audience: $this->audience(groups: []));

		$this->assertSame(['status' => 400, 'data' => ['error' => 'This instance cannot restrict a note to groups']], $answer);
	}//end testAGroupListResolvingToNothingIsRefused()

	/**
	 * A note for named groups cannot be public.
	 *
	 * @return void
	 */
	public function testAPublicNoteForGroupsIsRefused(): void {
		$this->notes->expects($this->never())->method('createNote');

		$params = ['message' => 'x', 'visibility' => 'public', 'audienceGroups' => ['g1']];
		$answer = $this->create(params: $params, audience: $this->audience(groups: ['g1']));

		$this->assertSame(['status' => 400, 'data' => ['error' => 'A note for named groups is internal and cannot be public']], $answer);
	}//end testAPublicNoteForGroupsIsRefused()

	/**
	 * Checked groups reach the draft.
	 *
	 * @return void
	 */
	public function testCheckedGroupsReachTheDraft(): void {
		$this->notes->expects($this->once())->method('createNote')
			->with(new NoteDraft(objectUuid: 'uuid-123', message: 'x', visibility: 'internal', parentId: null, readable: null, audienceGroups: ['g1']))
			->willReturn(['id' => 5, 'message' => 'x']);

		$params = ['message' => 'x', 'visibility' => 'internal', 'audienceGroups' => ['g1']];
		$answer = $this->create(params: $params, audience: $this->audience(groups: ['g1']));

		$this->assertSame(201, $answer['status']);
	}//end testCheckedGroupsReachTheDraft()

	/**
	 * An empty group list is no restriction at all, and needs no audience service.
	 *
	 * @return void
	 */
	public function testAnEmptyGroupListIsNoRestriction(): void {
		$this->notes->expects($this->once())->method('createNote')
			->with(new NoteDraft(objectUuid: 'uuid-123', message: 'x', visibility: null, parentId: null, readable: null, audienceGroups: []))
			->willReturn(['id' => 5, 'message' => 'x']);

		$this->assertSame(201, $this->create(params: ['message' => 'x', 'audienceGroups' => []], audience: null)['status']);
	}//end testAnEmptyGroupListIsNoRestriction()

	/**
	 * A reply to a note the writer cannot read is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAReplyToAnUnreadableNoteIsA422(): void {
		$this->visibility->expects($this->once())->method('effectiveFilter')->willReturn('public');
		$this->notes->method('requireNoteOf')->willThrowException(new \RuntimeException('no such note'));
		$this->notes->expects($this->never())->method('createNote');

		$answer = $this->create(params: ['message' => 'x', 'parentId' => 7], audience: null);

		$this->assertSame(['status' => 422, 'data' => ['error' => 'The note you reply to is not on this record.']], $answer);
	}//end testAReplyToAnUnreadableNoteIsA422()
}//end class
