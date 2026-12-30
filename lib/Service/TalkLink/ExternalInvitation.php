<?php

/**
 * ExternalInvitation: an e-mail guest invited into an object-linked Talk room.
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
 * @spec openspec/specs/integration-talk/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TalkLink;

/**
 * Who is invited into which linked room.
 *
 * ADR-011 Rule 2 operation object for TalkLinkService::invite().
 *
 * @spec openspec/specs/integration-talk/spec.md
 */
final class ExternalInvitation {

	/**
	 * Parent OR object uuid.
	 *
	 * @var string
	 */
	public readonly string $objectUuid;

	/**
	 * Talk room token.
	 *
	 * @var string
	 */
	public readonly string $roomToken;

	/**
	 * The guest's e-mail address.
	 *
	 * @var string
	 */
	public readonly string $email;

	/**
	 * Optional display name; the e-mail is used when empty.
	 *
	 * @var string|null
	 */
	public readonly ?string $displayName;

	/**
	 * Describe it.
	 *
	 * @param LinkedRoom  $room    The object and the room linked to it.
	 * @param TalkInvitee $invitee The guest's e-mail address and optional display name.
	 */
	public function __construct(LinkedRoom $room, TalkInvitee $invitee) {
		$this->objectUuid  = $room->objectUuid;
		$this->roomToken   = $room->roomToken;
		$this->email       = $invitee->email;
		$this->displayName = $invitee->displayName;
	}//end __construct()
}//end class
