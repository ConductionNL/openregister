<?php

/**
 * LinkedRoom: an object-linked Talk room, named by the object and the room token.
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
 * The object and the Talk room linked to it.
 *
 * @spec openspec/specs/integration-talk/spec.md
 */
final class LinkedRoom {

	/**
	 * Name the room.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 * @param string $roomToken  Talk room token.
	 */
	public function __construct(
		public readonly string $objectUuid,
		public readonly string $roomToken,
	) {
	}//end __construct()
}//end class
