<?php

/**
 * FlowViewer: who is listing flows, for the visibility rule of FlowMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * A non-administrator caller: their uid, their groups, and whether they may
 * see flows nobody owns yet (an imported flow waits there for adoption, which
 * takes the `flow.update` right).
 *
 * Administrators get no viewer at all: a null viewer means no restriction.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final readonly class FlowViewer {

	/**
	 * Constructor.
	 *
	 * @param string             $uid         The caller; empty sees nothing but unowned flows it may adopt.
	 * @param array<int, string> $groupIds    The caller's groups.
	 * @param bool               $seesUnowned Whether the caller may adopt flows (holds `flow.update`).
	 */
	public function __construct(
		public string $uid,
		public array $groupIds,
		public bool $seesUnowned,
	) {
	}//end __construct()

	/**
	 * The single-object form of the list rule: may this caller see this flow.
	 *
	 * Kept beside the SQL form ({@see \OCA\OpenRegister\Db\FlowMapper}) so
	 * the two answer from the same three facts: owner, share, unowned.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function sees(Flow $flow): bool {
		$owner = trim((string)$flow->getOwner());
		if ($owner === '') {
			return $this->seesUnowned;
		}

		if ($this->uid !== '' && $owner === $this->uid) {
			return true;
		}

		return FlowShares::grants(entries: $flow->getSharedWith(), ask: $this->ask(permission: FlowShares::PERMISSION_READ));
	}//end sees()

	/**
	 * Whether the caller may change this flow: its owner, or anyone who may adopt an unowned one.
	 *
	 * No share grants edit (design D4, D8).
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function mayEdit(Flow $flow): bool {
		$owner = trim((string)$flow->getOwner());
		if ($owner === '') {
			return $this->seesUnowned;
		}

		return $this->uid !== '' && $owner === $this->uid;
	}//end mayEdit()

	/**
	 * The groups a share may name to reach this caller: their own groups plus everyone.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function sharingGroups(): array {
		return FlowShares::withEveryone(groupIds: $this->groupIds);
	}//end sharingGroups()

	/**
	 * Whether the caller may run this flow: owner, or a `run` share.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function mayRun(Flow $flow): bool {
		$owner = trim((string)$flow->getOwner());
		if ($owner === '' || $this->uid === '') {
			return false;
		}

		if ($owner === $this->uid) {
			return true;
		}

		return FlowShares::grants(entries: $flow->getSharedWith(), ask: $this->ask(permission: FlowShares::PERMISSION_RUN));
	}//end mayRun()

	/**
	 * This viewer asking a share list for one permission.
	 *
	 * @param string $permission FlowShares::PERMISSION_READ or FlowShares::PERMISSION_RUN.
	 *
	 * @return array{uid: string, groupIds: array<int, string>, permission: string}
	 */
	private function ask(string $permission): array {
		return ['uid' => $this->uid, 'groupIds' => $this->groupIds, 'permission' => $permission];
	}//end ask()
}//end class
