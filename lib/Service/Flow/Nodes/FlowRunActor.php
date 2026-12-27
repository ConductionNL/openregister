<?php

/**
 * The accounts a flow step that changes objects deals with: the run identity and the people it names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;

/**
 * Resolves the run identity (`runAs`, else the person who triggered the run) and the accounts a step names.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
class FlowRunActor {

	/**
	 * Constructor.
	 *
	 * @param IUserManager  $users  The account directory.
	 * @param IGroupManager $groups Answers whether an account is an administrator.
	 */
	public function __construct(
		private readonly IUserManager $users,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The enabled account the run acts as.
	 *
	 * @param array $context The run context.
	 * @param IL10N $l10n    Translations for the refusal.
	 *
	 * @return IUser The account.
	 *
	 * @throws RuntimeException When the run names nobody, or nobody usable.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function user(array $context, IL10N $l10n): IUser {
		$uid = trim((string)($context['runAs'] ?? ''));
		if ($uid === '') {
			$uid = trim((string)($context['triggeredBy'] ?? ''));
		}

		if ($uid === '') {
			throw new RuntimeException($l10n->t('This flow run acts as nobody, so this step cannot change anything. Set who the flow runs as.'));
		}

		$user = $this->enabled(uid: $uid);
		if ($user === null) {
			throw new RuntimeException($l10n->t('This flow run acts as "%s", which is not an enabled user account.', [$uid]));
		}

		return $user;
	}//end user()

	/**
	 * The enabled account with this id, or null.
	 *
	 * @param string $uid The account id.
	 *
	 * @return IUser|null The account.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function enabled(string $uid): ?IUser {
		$user = $this->users->get(trim($uid));
		if ($user === null || $user->isEnabled() === false) {
			return null;
		}

		return $user;
	}//end enabled()

	/**
	 * Whether an account is an administrator.
	 *
	 * @param IUser $user The account.
	 *
	 * @return bool True for an administrator.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public function isAdmin(IUser $user): bool {
		return $this->groups->isAdmin($user->getUID());
	}//end isAdmin()
}//end class
