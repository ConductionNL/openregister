<?php

/**
 * Accepts a new user or group grant for its recipients by core's own auto-accept rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/platform-share-provider/specs/platform-share-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\IConfig;
use OCP\IGroupManager;
use OCP\Share\IManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Core stores every user share as pending and leaves accepting it to
 * files_sharing's ShareCreatedEvent listener. On an object folder the Activity
 * app's listener for that event throws (the sharer has no path to a folder the
 * system user owns), and core stops dispatching, so the grant stayed pending:
 * absent from the recipient's files and from shared with you (measured live,
 * 5 Dec 2026). This applies the same rule after the grant is created.
 *
 * @spec openspec/changes/platform-share-provider/specs/platform-share-provider/spec.md
 */
final class GrantAcceptance {
	/**
	 * Constructor.
	 *
	 * @param IManager        $shareManager Core share manager.
	 * @param IConfig         $config       System and user configuration.
	 * @param IGroupManager   $groups       Group members of a group grant.
	 * @param LoggerInterface $logger       Where a failed accept is logged.
	 */
	public function __construct(
		private readonly IManager $shareManager,
		private readonly IConfig $config,
		private readonly IGroupManager $groups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Accept the share for each recipient that core would auto-accept it for.
	 *
	 * @param IShare $share The created share.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/platform-share-provider/specs/platform-share-provider/spec.md
	 */
	public function acceptFor(IShare $share): void {
		foreach ($this->recipients(share: $share) as $recipient) {
			if ($this->autoAccepts(userId: $recipient) === false) {
				continue;
			}

			try {
				$this->shareManager->acceptShare($share, $recipient);
			} catch (Throwable $e) {
				$this->logger->warning(
					message: '[GrantAcceptance] Could not accept a grant for its recipient',
					context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
				);
			}
		}
	}//end acceptFor()

	/**
	 * The users a share reaches: its user, or the members of its group.
	 *
	 * @param IShare $share The share.
	 *
	 * @return array<int, string> User ids.
	 */
	private function recipients(IShare $share): array {
		if ((int)$share->getShareType() === IShare::TYPE_USER) {
			return [(string)$share->getSharedWith()];
		}

		if ((int)$share->getShareType() !== IShare::TYPE_GROUP) {
			return [];
		}

		$group = $this->groups->get((string)$share->getSharedWith());
		if ($group === null) {
			return [];
		}

		return array_values(array_map(static fn ($user): string => (string)$user->getUID(), $group->getUsers()));
	}//end recipients()

	/**
	 * Core's rule (files_sharing UserShareAcceptanceListener): accepted unless
	 * acceptance is forced, or the user (or the instance default) says no.
	 *
	 * @param string $userId The recipient.
	 *
	 * @return bool True when core would accept the share for this user.
	 */
	private function autoAccepts(string $userId): bool {
		if ($this->config->getSystemValueBool('sharing.force_share_accept', false) === true) {
			return false;
		}

		$default = 'yes';
		if ($this->config->getSystemValueBool('sharing.enable_share_accept', false) === true) {
			$default = 'no';
		}

		return $this->config->getUserValue($userId, 'files_sharing', 'default_accept', $default) === 'yes';
	}//end autoAccepts()
}//end class
