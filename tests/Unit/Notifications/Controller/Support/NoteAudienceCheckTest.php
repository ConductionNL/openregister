<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the note audience check (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\NoteAudienceCheck;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NotesOptionalServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * A note may be restricted to groups only where the instance can do so, with a
 * well-formed group list, and never as a public note.
 */
class NoteAudienceCheckTest extends TestCase {

	/**
	 * A check over the given audience, for a note of the given visibility.
	 *
	 * @param TimelineAudience|null $audience   The audience service, or none.
	 * @param string|null           $visibility The note's visibility.
	 *
	 * @return NoteAudienceCheck The check.
	 */
	private function check(?TimelineAudience $audience, ?string $visibility = null): NoteAudienceCheck {
		$visibilities = $this->createMock(originalClassName: TimelineVisibilityService::class);
		$visibilities->method('normalise')->willReturnMap(
			valueMap: [['public', TimelineVisibilityService::PUBLIC_ENTRY], [null, 'internal']]
		);

		$services = new NotesControllerServices(
			noteService: $this->createMock(originalClassName: NoteServiceInterface::class),
			objectService: $this->createMock(originalClassName: ObjectOperationsInterface::class),
			visibility: $visibilities,
			timeline: $this->createMock(originalClassName: TimelineWriteService::class),
			optional: new NotesOptionalServices(audience: $audience)
		);

		return new NoteAudienceCheck(services: $services, visibility: $visibility);
	}//end check()

	/**
	 * An audience service that can restrict and reads the given groups.
	 *
	 * @param array<int, string>|null $groups The groups it reads, or null to refuse the payload.
	 * @param bool                    $can    Whether it can restrict at all.
	 *
	 * @return TimelineAudience The service.
	 */
	private function audience(?array $groups, bool $can = true): TimelineAudience {
		$audience = $this->createMock(originalClassName: TimelineAudience::class);
		$audience->method('canRestrict')->willReturn(value: $can);
		if ($groups === null) {
			$audience->method('fromPayload')->willThrowException(exception: new TimelineValidationException(errors: ['audienceGroups' => 'not a list']));
		} else {
			$audience->method('fromPayload')->willReturn(value: $groups);
		}

		return $audience;
	}//end audience()

	/**
	 * The refusal's status and error.
	 *
	 * @param array{groups: array<int, string>, refusal: ?JSONResponse} $result The check's result.
	 *
	 * @return array{int, string} The status and the error.
	 */
	private static function refusal(array $result): array {
		$response = $result['refusal'];

		return [$response->getStatus(), $response->getData()['error']];
	}//end refusal()

	/**
	 * Without requested groups the note is for everyone who may read it.
	 *
	 * @return void
	 */
	public function testNoGroupsRequestedIsNoRestriction(): void {
		foreach ([[], ['audienceGroups' => null], ['audienceGroups' => []], ['audienceGroups' => '']] as $data) {
			$this->assertSame(expected: ['groups' => [], 'refusal' => null], actual: $this->check(audience: null)->of(data: $data));
		}
	}//end testNoGroupsRequestedIsNoRestriction()

	/**
	 * Without requested groups the audience service is never asked.
	 *
	 * @return void
	 */
	public function testNoGroupsRequestedNeverAsksTheAudience(): void {
		$audience = $this->createMock(originalClassName: TimelineAudience::class);
		$audience->expects($this->never())->method('canRestrict');
		$audience->expects($this->never())->method('fromPayload');

		foreach ([[], ['audienceGroups' => null], ['audienceGroups' => []], ['audienceGroups' => '']] as $data) {
			$this->assertSame(expected: ['groups' => [], 'refusal' => null], actual: $this->check(audience: $audience)->of(data: $data));
		}
	}//end testNoGroupsRequestedNeverAsksTheAudience()

	/**
	 * The string '0' names a group: the strict comparison does not read it as empty.
	 *
	 * @return void
	 */
	public function testTheStringZeroIsARequestedGroup(): void {
		$expected = [400, 'This instance cannot restrict a note to groups'];

		$this->assertSame(expected: $expected, actual: self::refusal(result: $this->check(audience: null)->of(data: ['audienceGroups' => '0'])));
	}//end testTheStringZeroIsARequestedGroup()

	/**
	 * Requested groups on an internal note are kept.
	 *
	 * @return void
	 */
	public function testRequestedGroupsAreKept(): void {
		$result = $this->check(audience: $this->audience(groups: ['legal', 'hr']))->of(data: ['audienceGroups' => ['legal', 'hr']]);

		$this->assertSame(expected: ['groups' => ['legal', 'hr'], 'refusal' => null], actual: $result);
	}//end testRequestedGroupsAreKept()

	/**
	 * An instance without an audience service, or one that cannot restrict, refuses.
	 *
	 * @return void
	 */
	public function testAnInstanceThatCannotRestrictRefuses(): void {
		$expected = [400, 'This instance cannot restrict a note to groups'];

		$this->assertSame(expected: $expected, actual: self::refusal(result: $this->check(audience: null)->of(data: ['audienceGroups' => ['legal']])));
		$cannot = $this->check(audience: $this->audience(groups: ['legal'], can: false));
		$this->assertSame(expected: $expected, actual: self::refusal(result: $cannot->of(data: ['audienceGroups' => ['legal']])));
		$none = $this->check(audience: $this->audience(groups: []));
		$this->assertSame(expected: $expected, actual: self::refusal(result: $none->of(data: ['audienceGroups' => ['ghost']])));
	}//end testAnInstanceThatCannotRestrictRefuses()

	/**
	 * A group list that does not read as one is refused.
	 *
	 * @return void
	 */
	public function testAMalformedGroupListIsRefused(): void {
		$result = $this->check(audience: $this->audience(groups: null))->of(data: ['audienceGroups' => 'legal']);

		$this->assertSame(expected: [400, 'audienceGroups must be a list of group ids'], actual: self::refusal(result: $result));
	}//end testAMalformedGroupListIsRefused()

	/**
	 * A public note cannot be for named groups.
	 *
	 * @return void
	 */
	public function testAPublicNoteCannotBeRestricted(): void {
		$result = $this->check(audience: $this->audience(groups: ['legal']), visibility: 'public')->of(data: ['audienceGroups' => ['legal']]);

		$this->assertSame(expected: [400, 'A note for named groups is internal and cannot be public'], actual: self::refusal(result: $result));
		$this->assertSame(expected: [], actual: $result['groups']);
	}//end testAPublicNoteCannotBeRestricted()
}//end class
