<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TalkLink
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TalkLink;

use Closure;
use Exception;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use Throwable;

/**
 * Invites an external (e-mail) participant into a linked Talk room.
 *
 * @spec openspec/specs/guardian-participant-messaging-leaf/spec.md
 * @spec openspec/specs/integration-talk/spec.md
 */
final class TalkInvitations {
	/**
	 * Build the invitation flow.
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
	 * Invite an external participant to a linked room by email.
	 *
	 * @param ExternalInvitation $invitation Who is invited into which linked room.
	 * @param Closure            $userUid    Returns the current user id; called after the checks, throws when nobody is logged in.
	 *
	 * @return array<string, mixed> The invite result; degraded shape when Talk's participant API is unavailable.
	 *
	 * @throws Exception When the room is not linked (404), the schema does not opt in (403), the email is malformed (400).
	 *
	 * @spec openspec/specs/integration-talk/spec.md
	 */
	public function invite(ExternalInvitation $invitation, Closure $userUid): array {
		$link = $this->talkLinkMapper->findByObjectAndRoom($invitation->objectUuid, $invitation->roomToken);
		if ($link === null) {
			throw new Exception('Talk link not found', 404);
		}

		$this->assertAllowed(link: $link, email: $invitation->email);

		$targets = $this->resolveTargets(roomToken: $invitation->roomToken, userUid: $userUid());
		if ($targets['degraded'] === true) {
			return ['invited' => false, 'unavailable' => true, 'cause' => $targets['cause']];
		}

		return $this->send(targets: $targets, invitation: $invitation);
	}//end invite()

	/**
	 * Refuse an invite whose schema has not opted in, or whose email is malformed.
	 *
	 * @param TalkLink $link  The resolved link row (carries the schema id).
	 * @param string   $email The caller-submitted email address.
	 *
	 * @return void
	 *
	 * @throws Exception When the schema does not opt in (403) or the email is malformed (400).
	 */
	private function assertAllowed(TalkLink $link, string $email): void {
		if ($this->schemaAllowsExternalParticipants(schemaId: (int)$link->getSchemaId()) === false) {
			throw new Exception('This schema does not allow external Talk participants', 403);
		}

		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new Exception('Invalid email address', 400);
		}
	}//end assertAllowed()

	/**
	 * Resolve the Talk room and participant service an invite needs, or a degrade descriptor.
	 *
	 * @param string $roomToken Talk room token.
	 * @param string $userUid   Current user id (for room lookup).
	 *
	 * @return array{degraded: bool, cause?: string, room?: object, participantService?: object}
	 */
	private function resolveTargets(string $roomToken, string $userUid): array {
		$room = $this->findRoom(roomToken: $roomToken, userUid: $userUid);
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
	private function findRoom(string $roomToken, string $userUid): object|string {
		$manager = $this->talk->manager();
		if ($manager === null) {
			return 'talk-not-available';
		}

		$room = $this->talk->findRoom(session: new TalkSession(manager: $manager, userUid: $userUid), roomToken: $roomToken);
		if ($room === null) {
			return 'room-not-found';
		}

		return $room;
	}//end findRoom()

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
		$resolvedDisplayName = $invitation->displayName;
		if ($resolvedDisplayName === null || $resolvedDisplayName === '') {
			$resolvedDisplayName = $email;
		}

		try {
			$targets['participantService']->addUsers($targets['room'], [
				['actorType' => 'emails', 'actorId' => $email, 'displayName' => $resolvedDisplayName],
			]);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('Failed to invite external Talk participant: ' . $e->getMessage());
			return ['invited' => false, 'unavailable' => true, 'cause' => $e->getMessage()];
		}

		return ['invited' => true, 'actorType' => 'emails', 'actorId' => $email];
	}//end send()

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
