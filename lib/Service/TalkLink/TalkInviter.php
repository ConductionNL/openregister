<?php

/**
 * TalkInviter — adds an e-mail guest to a linked Talk room.
 *
 * Split out of TalkLinkService: the Talk-facing half of the external
 * invitation (room lookup, participant service, the addUsers call and the
 * result shape). The link lookup and the schema opt-in stay with the service.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TalkLink
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TalkLink;

use OCA\OpenRegister\Service\LinkServiceRuntimeInterface;
use Throwable;

/**
 * TalkInviter.
 *
 * @spec openspec/specs/guardian-participant-messaging-leaf/spec.md
 * @spec openspec/specs/integration-talk/spec.md
 */
class TalkInviter {
	/**
	 * Constructor.
	 *
	 * @param TalkGateway        $talk    Late-bound Talk services.
	 * @param LinkServiceRuntimeInterface $runtime The logger.
	 */
	public function __construct(
		private readonly TalkGateway $talk,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Invite an e-mail guest into the invitation's room.
	 *
	 * @param ExternalInvitation $invitation Who is invited into which room.
	 * @param string             $userUid    Current user id (for room lookup).
	 *
	 * @return array<string, mixed> The invite result; the degraded shape when Talk cannot take it.
	 *
	 * @spec openspec/specs/integration-talk/spec.md
	 */
	public function invite(ExternalInvitation $invitation, string $userUid): array {
		$targets = $this->resolveTargets(roomToken: $invitation->roomToken, userUid: $userUid);
		if ($targets['degraded'] === true) {
			return ['invited' => false, 'unavailable' => true, 'cause' => $targets['cause']];
		}

		return $this->send(targets: $targets, invitation: $invitation);
	}//end invite()

	/**
	 * Resolve the Talk room and participant service an invite needs, or a degrade descriptor.
	 *
	 * @param string $roomToken Talk room token.
	 * @param string $userUid   Current user id (for room lookup).
	 *
	 * @return array{degraded: bool, cause?: string, room?: object, participantService?: object}
	 */
	private function resolveTargets(string $roomToken, string $userUid): array {
		$room = $this->room(roomToken: $roomToken, userUid: $userUid);
		if (is_string($room) === true) {
			return ['degraded' => true, 'cause' => $room];
		}

		$participantService = $this->talk->participantService();
		if ($participantService === null || method_exists($participantService, 'addUsers') === false) {
			return ['degraded' => true, 'cause' => 'participant-service-unavailable'];
		}

		return ['degraded' => false, 'room' => $room, 'participantService' => $participantService];
	}//end resolveTargets()

	/**
	 * The room an invite goes to, or why it cannot be found.
	 *
	 * @param string $roomToken Talk room token.
	 * @param string $userUid   Current user id (for room lookup).
	 *
	 * @return object|string The Talk room, or the degrade cause.
	 */
	private function room(string $roomToken, string $userUid): object|string {
		$manager = $this->talk->manager();
		if ($manager === null) {
			return 'talk-not-available';
		}

		$room = $this->talk->findRoom(session: new TalkSession(manager: $manager, userUid: $userUid), roomToken: $roomToken);
		if ($room === null) {
			return 'room-not-found';
		}

		return $room;
	}//end room()

	/**
	 * Add the e-mail guest to the room and shape the result.
	 *
	 * @param array<string, mixed> $targets    The resolved room and participant service.
	 * @param ExternalInvitation   $invitation Who is invited.
	 *
	 * @return array<string, mixed> The invite result, or the degraded shape on failure.
	 */
	private function send(array $targets, ExternalInvitation $invitation): array {
		$email = $invitation->email;

		try {
			$targets['participantService']->addUsers($targets['room'], [
				['actorType' => 'emails', 'actorId' => $email, 'displayName' => $this->displayName(invitation: $invitation)],
			]);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('Failed to invite external Talk participant: ' . $e->getMessage());
			return ['invited' => false, 'unavailable' => true, 'cause' => $e->getMessage()];
		}

		return ['invited' => true, 'actorType' => 'emails', 'actorId' => $email];
	}//end send()

	/**
	 * The name an invitee is shown under: the given display name, else the email address.
	 *
	 * @param ExternalInvitation $invitation The object, room and invitee.
	 *
	 * @return string
	 */
	private function displayName(ExternalInvitation $invitation): string {
		$resolvedDisplayName = $invitation->displayName;
		if ($resolvedDisplayName === null || $resolvedDisplayName === '') {
			$resolvedDisplayName = $invitation->email;
		}

		return $resolvedDisplayName;
	}//end displayName()
}//end class
