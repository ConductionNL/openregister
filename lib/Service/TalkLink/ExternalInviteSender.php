<?php

/**
 * ExternalInviteSender: invites an e-mail guest into an object-linked Talk room.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TalkLink
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/guardian-participant-messaging-leaf/spec.md
 * @spec openspec/specs/integration-talk/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TalkLink;

use Exception;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use Throwable;

/**
 * Checks an invitation against the link and its schema, then adds the guest to the room.
 *
 * @spec openspec/specs/integration-talk/spec.md
 */
final class ExternalInviteSender {

	/**
	 * Constructor.
	 *
	 * @param TalkLinkMapperInterface $talkLinkMapper Persistence for link rows.
	 * @param SchemaMapperInterface   $schemaMapper   Resolves the schema (external-participant opt-in check).
	 * @param TalkGateway             $talk           Late-bound Talk services.
	 * @param LinkServiceRuntime      $runtime        The logger.
	 */
	public function __construct(
		private readonly TalkLinkMapperInterface $talkLinkMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly TalkGateway $talk,
		private readonly LinkServiceRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Refuse an invitation for an unlinked room, a schema that has not opted in, or a malformed email.
	 *
	 * @param ExternalInvitation $invitation The object, room and invitee.
	 *
	 * @return void
	 *
	 * @throws Exception When the room is not linked (404), the schema does not opt in (403) or the email is malformed (400).
	 *
	 * @spec openspec/specs/integration-talk/spec.md
	 */
	public function assertAllowed(ExternalInvitation $invitation): void {
		$link = $this->invitedRoomLink(invitation: $invitation);
		$this->assertInviteAllowed(link: $link, email: $invitation->email);
	}//end assertAllowed()

	/**
	 * Invite an e-mail guest into a linked room.
	 *
	 * @param ExternalInvitation $invitation The object, room and invitee.
	 * @param string             $userUid    The inviting user.
	 *
	 * @return array<string, mixed> The invite result; degrades to `{invited: false, unavailable: true, cause: ...}`.
	 *
	 * @spec openspec/specs/integration-talk/spec.md
	 */
	public function send(ExternalInvitation $invitation, string $userUid): array {
		$targets = $this->resolveInviteTargets(roomToken: $invitation->roomToken, userUid: $userUid);
		if ($targets['degraded'] === true) {
			return ['invited' => false, 'unavailable' => true, 'cause' => $targets['cause']];
		}

		return $this->sendInvite(targets: $targets, invitation: $invitation);
	}//end send()

	/**
	 * The link of the room an invitation is for.
	 *
	 * @param ExternalInvitation $invitation The object, room and invitee.
	 *
	 * @return TalkLink
	 *
	 * @throws Exception When the object does not link the room (404).
	 */
	private function invitedRoomLink(ExternalInvitation $invitation): TalkLink {
		$link = $this->talkLinkMapper->findByObjectAndRoom($invitation->objectUuid, $invitation->roomToken);
		if ($link === null) {
			throw new Exception('Talk link not found', 404);
		}

		return $link;
	}//end invitedRoomLink()

	/**
	 * Refuse an invite whose schema has not opted in, or whose email is malformed.
	 *
	 * @param TalkLink $link The resolved link row (carries the schema id).
	 * @param string $email The caller-submitted email address.
	 *
	 * @return void
	 *
	 * @throws Exception When the schema does not opt in (403) or the email is malformed (400).
	 */
	private function assertInviteAllowed(TalkLink $link, string $email): void {
		if ($this->schemaAllowsExternalParticipants(schemaId: (int)$link->getSchemaId()) === false) {
			throw new Exception('This schema does not allow external Talk participants', 403);
		}

		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new Exception('Invalid email address', 400);
		}
	}//end assertInviteAllowed()

	/**
	 * Resolve the Talk room and participant service an invite needs, or a degrade descriptor.
	 *
	 * @param string $roomToken Talk room token.
	 * @param string $userUid Current user id (for room lookup).
	 *
	 * @return array{degraded: bool, cause?: string, room?: object, participantService?: object}
	 */
	private function resolveInviteTargets(string $roomToken, string $userUid): array {
		$room = $this->inviteRoom(roomToken: $roomToken, userUid: $userUid);
		if (is_string($room) === true) {
			return ['degraded' => true, 'cause' => $room];
		}

		$participantService = $this->talk->participantService();
		if ($participantService === null || method_exists($participantService, 'addUsers') === false) {
			return ['degraded' => true, 'cause' => 'participant-service-unavailable'];
		}

		return ['degraded' => false, 'room' => $room, 'participantService' => $participantService];
	}//end resolveInviteTargets()

	/**
	 * The room an invite goes to, or why it cannot be found.
	 *
	 * @param string $roomToken Talk room token.
	 * @param string $userUid   Current user id (for room lookup).
	 *
	 * @return object|string The Talk room, or the degrade cause.
	 */
	private function inviteRoom(string $roomToken, string $userUid): object|string {
		$manager = $this->talk->manager();
		if ($manager === null) {
			return 'talk-not-available';
		}

		$room = $this->talk->findRoom(session: new TalkSession(manager: $manager, userUid: $userUid), roomToken: $roomToken);
		if ($room === null) {
			return 'room-not-found';
		}

		return $room;
	}//end inviteRoom()

	/**
	 * Add the e-mail guest to the room and shape the result.
	 *
	 * @param array<string, mixed> $targets    The resolved room and participant service.
	 * @param ExternalInvitation   $invitation Who is invited.
	 *
	 * @return array<string, mixed> The invite result, or the degraded shape on failure.
	 */
	private function sendInvite(array $targets, ExternalInvitation $invitation): array {
		$email = $invitation->email;
		$resolvedDisplayName = $this->inviteeDisplayName(invitation: $invitation);

		try {
			$targets['participantService']->addUsers($targets['room'], [
				['actorType' => 'emails', 'actorId' => $email, 'displayName' => $resolvedDisplayName],
			]);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('Failed to invite external Talk participant: ' . $e->getMessage());
			return ['invited' => false, 'unavailable' => true, 'cause' => $e->getMessage()];
		}

		return ['invited' => true, 'actorType' => 'emails', 'actorId' => $email];
	}//end sendInvite()

	/**
	 * The name an invitee is shown under: the given display name, else the email address.
	 *
	 * @param ExternalInvitation $invitation The object, room and invitee.
	 *
	 * @return string
	 */
	private function inviteeDisplayName(ExternalInvitation $invitation): string {
		$resolvedDisplayName = $invitation->displayName;
		if ($resolvedDisplayName === null || $resolvedDisplayName === '') {
			$resolvedDisplayName = $invitation->email;
		}

		return $resolvedDisplayName;
	}//end inviteeDisplayName()

	/**
	 * Whether a schema opts into external (non-Nextcloud-user) Talk participants.
	 *
	 * @param int $schemaId The schema id to check.
	 *
	 * @return bool
	 */
	private function schemaAllowsExternalParticipants(int $schemaId): bool {
		try {
			$schema = $this->schemaMapper->find(id: (string)$schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return false;
		}

		$configuration = $schema->getConfiguration();
		if (is_array($configuration) === false) {
			return false;
		}

		return ($configuration['x-openregister-talk-participants'] ?? false) === true;
	}//end schemaAllowsExternalParticipants()
}//end class
