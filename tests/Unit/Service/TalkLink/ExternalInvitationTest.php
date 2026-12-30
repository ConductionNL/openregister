<?php

/**
 * An invitation is built from the linked room and the invitee, and reads as one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-talk/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TalkLink;

use OCA\OpenRegister\Service\TalkLink\ExternalInvitation;
use OCA\OpenRegister\Service\TalkLink\LinkedRoom;
use OCA\OpenRegister\Service\TalkLink\TalkInvitee;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ExternalInvitation, LinkedRoom and TalkInvitee.
 */
#[CoversClass(ExternalInvitation::class)]
#[CoversClass(LinkedRoom::class)]
#[CoversClass(TalkInvitee::class)]
class ExternalInvitationTest extends TestCase {

	/**
	 * The room's object and token and the invitee's address and name each land in their own field.
	 *
	 * @return void
	 */
	public function testTheRoomAndTheInviteeFillTheirOwnFields(): void {
		$invitation = new ExternalInvitation(
			room: new LinkedRoom(objectUuid: 'abc-123', roomToken: 'room-tok'),
			invitee: new TalkInvitee(email: 'guardian@example.test', displayName: 'Jan de Vries')
		);

		self::assertSame(
			expected: ['abc-123', 'room-tok', 'guardian@example.test', 'Jan de Vries'],
			actual: [$invitation->objectUuid, $invitation->roomToken, $invitation->email, $invitation->displayName]
		);
	}//end testTheRoomAndTheInviteeFillTheirOwnFields()

	/**
	 * An invitee without a display name leaves it null, so the service falls back to the e-mail.
	 *
	 * @return void
	 */
	public function testAnInviteeWithoutANameHasNone(): void {
		$invitation = new ExternalInvitation(
			room: new LinkedRoom(objectUuid: 'abc-123', roomToken: 'room-tok'),
			invitee: new TalkInvitee(email: 'guardian@example.test')
		);

		self::assertNull(actual: $invitation->displayName);
		self::assertSame(expected: 'guardian@example.test', actual: $invitation->email);
	}//end testAnInviteeWithoutANameHasNone()
}//end class
