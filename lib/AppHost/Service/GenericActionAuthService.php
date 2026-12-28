<?php

/**
 * OpenRegister AppHost — Generic Action Authorization Service
 *
 * Engine-owned generalisation of the per-app `ActionAuthService` implementing
 * the ADR-023 action-level authorization pattern: each controller method
 * declares a dot-separated action name (e.g. "item.publish") and delegates the
 * decision to this service, which resolves the action against an admin-managed
 * matrix stored in IAppConfig under the CALLING (leaf) app id.
 *
 * Per ADR-023:
 *   - Data RBAC (who reads/writes which objects) is OpenRegister's job.
 *   - Action RBAC (who may invoke which controller method) is this service.
 *   - Admin-only operations bypass this service via #[AuthorizedAdminSetting].
 *
 * Admin users always pass (break-glass). The matrix defaults to admin-only for
 * every declared action — first-install-safe / fail-closed posture.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCA\OpenRegister\Kernel\Contracts\ActionGrantGroups;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * Generic action-level authorization service for AppHost-adopting apps.
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.2
 */
class GenericActionAuthService {
	/**
	 * IAppConfig key holding the JSON-encoded matrix.
	 */
	protected const CONFIG_KEY = 'actions';

	/**
	 * Matrix value meaning "any signed-in user", as an explicit, revocable grant.
	 *
	 * WHY THIS EXISTS
	 * ---------------
	 * The matrix was fail-closed with no way to say "open". Every value denied
	 * non-admins — an unknown action, an empty list and `['admin']` alike — so
	 * the only thing an action could be was admin-only. That made the matrix
	 * unusable for any behaviour that is currently open: adding the action at
	 * all would lock out everyone who can do it today, which is why an
	 * already-open operation never got an entry and therefore never became
	 * configurable.
	 *
	 * With this, "open" is a value the matrix can hold. An admin sees the
	 * action listed, sees that everyone may do it, and can narrow it to real
	 * groups — instead of the action being invisible because naming it would
	 * have broken the instance.
	 *
	 * It is NOT a default. An action with no entry still denies: absence keeps
	 * meaning no.
	 *
	 * @var string
	 */
	public const EVERYONE = ActionGrantGroups::EVERYONE;

	/**
	 * Constructor.
	 *
	 * @param string $appId The calling (leaf) app id.
	 * @param IAppConfig $appConfig App config store for the matrix.
	 * @param IGroupManager $groupManager Group manager for resolving user groups.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Require that the user may perform the named action.
	 *
	 * Admin users always pass. Non-admins pass when the entry grants
	 * {@see EVERYONE}, or when any of their groups intersects it. Fail-closed
	 * otherwise: an unknown action or an admin-only entry denies non-admins.
	 *
	 * @param IUser $user The authenticated user.
	 * @param string $action Dot-separated action name (e.g. "item.publish").
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the user's groups don't match.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.2
	 */
	public function requireAction(IUser $user, string $action): void {
		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			return;
		}

		$allowedGroups = $this->getAllowedGroups(action: $action);

		// An explicit "everyone" grant. The user is already authenticated by
		// the time a controller calls this, so there is nothing further to
		// check — but the action stays in the matrix, visible and revocable.
		if (in_array(self::EVERYONE, $allowedGroups, true) === true) {
			return;
		}

		$refusal = $this->groupGrantRefusal(user: $user, allowedGroups: $allowedGroups);
		if ($refusal !== null) {
			throw new OCSForbiddenException("Action '{$action}' {$refusal}");
		}
	}//end requireAction()

	/**
	 * Why a non-admin user may not take an action granted to these groups, or null when they may.
	 *
	 * The user may when they are in one of the action's non-admin groups.
	 *
	 * @param IUser    $user          The authenticated user, not an admin.
	 * @param string[] $allowedGroups The groups the action is granted to.
	 *
	 * @return string|null 'requires admin rights', 'not allowed for your groups', or null.
	 */
	private function groupGrantRefusal(IUser $user, array $allowedGroups): ?string {
		if (count($allowedGroups) === 0 || $allowedGroups === ['admin']) {
			return 'requires admin rights';
		}

		$userGroups = $this->groupManager->getUserGroupIds($user);
		$nonAdminAllowed = array_values(array_diff($allowedGroups, ['admin']));

		if (count(array_intersect($userGroups, $nonAdminAllowed)) === 0) {
			return 'not allowed for your groups';
		}

		return null;
	}//end groupGrantRefusal()

	/**
	 * Check whether the user may perform the named action (non-throwing).
	 *
	 * @param IUser $user The authenticated user.
	 * @param string $action Dot-separated action name.
	 *
	 * @return bool True if the user may perform the action.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.2
	 */
	public function can(IUser $user, string $action): bool {
		try {
			$this->requireAction(user: $user, action: $action);
			return true;
		} catch (OCSForbiddenException $e) {
			return false;
		}
	}//end can()

	/**
	 * Groups allowed to perform the action, or ["admin"] when undeclared.
	 *
	 * @param string $action Dot-separated action name.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.2
	 */
	public function getAllowedGroups(string $action): array {
		$matrix = $this->getMatrix();
		return $matrix[$action] ?? ['admin'];
	}//end getAllowedGroups()

	/**
	 * The full action-to-groups matrix. Missing/malformed config → empty
	 * (default-deny: getAllowedGroups falls back to ["admin"]).
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.2
	 */
	public function getMatrix(): array {
		$matrix = [];
		foreach ($this->storedMatrix() as $action => $groups) {
			if (is_string($action) === false || is_array($groups) === false) {
				continue;
			}

			$matrix[$action] = self::groupNames(groups: $groups);
		}

		return $matrix;
	}//end getMatrix()

	/**
	 * The stored matrix as decoded; empty when it is not valid JSON or not an object.
	 *
	 * @return array
	 */
	private function storedMatrix(): array {
		$json = $this->appConfig->getValueString($this->appId, static::CONFIG_KEY, '{}');

		try {
			$decoded = json_decode($json, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			return [];
		}

		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end storedMatrix()

	/**
	 * The distinct non-empty group names of one action, in stored order.
	 *
	 * @param array $groups The stored groups of an action.
	 *
	 * @return array<int, string>
	 */
	private static function groupNames(array $groups): array {
		$clean = [];
		foreach ($groups as $group) {
			if (is_string($group) === true && $group !== '') {
				$clean[] = $group;
			}
		}

		return array_values(array_unique($clean));
	}//end groupNames()

	/**
	 * Write the full matrix. Caller MUST enforce admin-only before invoking;
	 * this method does not gate writes (called from an admin-only endpoint).
	 *
	 * @param array<string, array<int, string>> $matrix The new matrix.
	 *
	 * @return void
	 *
	 * @throws \JsonException When the matrix cannot be encoded.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.2
	 */
	public function setMatrix(array $matrix): void {
		$normalized = [];
		foreach ($matrix as $action => $groups) {
			$clean = [];
			foreach ($groups as $group) {
				if ($group !== '') {
					$clean[] = $group;
				}
			}

			$normalized[$action] = array_values(array_unique($clean));
		}

		$json = json_encode($normalized, flags: JSON_THROW_ON_ERROR);
		$this->appConfig->setValueString($this->appId, static::CONFIG_KEY, $json);
	}//end setMatrix()

	/**
	 * Add the actions the matrix lacks, never touching an entry it already has.
	 *
	 * An entry already stored may be an administrator's narrowing, so only keys
	 * absent from the stored matrix are written.
	 *
	 * @param array<string, array<int, string>> $actions Groups per action to add when absent.
	 *
	 * @return array<int, string> The actions that were added.
	 *
	 * @throws \JsonException When the matrix cannot be encoded.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
	 */
	public function addMissing(array $actions): array {
		$existing = $this->getMatrix();
		$missing  = array_diff_key($actions, $existing);
		if ($missing === []) {
			return [];
		}

		$this->setMatrix(matrix: array_merge($existing, $missing));
		return array_map('strval', array_keys($missing));
	}//end addMissing()

	/**
	 * List all action keys currently in the matrix.
	 *
	 * @return array<int, string>
	 */
	public function getActions(): array {
		return array_keys($this->getMatrix());
	}//end getActions()
}//end class
