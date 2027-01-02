<?php

/**
 * The name a note's author is shown under in a `noteAdded` firing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\AccessLinkNamesInterface;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The name a note's author is shown under: a user's display name, a link's
 * label, else the actor id.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
 */
final class NoteAuthorNames {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface               $logger Records a link author that could not be found.
	 * @param IUserManager|null             $users  The display name of a user author.
	 * @param AccessLinkNamesInterface|null $links  The label of a link author.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IUserManager $users = null,
		private readonly ?AccessLinkNamesInterface $links = null,
	) {
	}//end __construct()

	/**
	 * The author's name: a user's display name, a link's label, else the actor id.
	 *
	 * @param string $type The actor type.
	 * @param string $id   The actor id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
	 */
	public function nameOf(string $type, string $id): string {
		if ($type === NoteTriggerContext::USER_ACTOR) {
			$name = $this->users?->getDisplayName($id);
			if (is_string($name) === true && $name !== '') {
				return $name;
			}

			return $id;
		}

		if ($type === NoteTriggerContext::LINK_ACTOR) {
			return ($this->linkName(principal: $id) ?? $id);
		}

		return $id;
	}//end nameOf()

	/**
	 * The label of the link a principal id names, or null when it cannot be found.
	 *
	 * @param string $principal The link principal id (`link:<uuid>`).
	 *
	 * @return string|null
	 */
	private function linkName(string $principal): ?string {
		try {
			return $this->links?->linkName(principal: $principal);
		} catch (Throwable $e) {
			$this->logger->info(sprintf('[NoteTriggerContext] link author not found: %s', $e->getMessage()));
			return null;
		}
	}//end linkName()
}//end class
