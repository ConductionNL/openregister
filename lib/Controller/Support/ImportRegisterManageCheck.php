<?php

/**
 * OpenRegister import register manage check
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;

/**
 * The register an import preview names, and whether the caller may manage it:
 * an import writes into the register, so it needs the register's manage right.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportRegisterManageCheck {
	/**
	 * The register lookup.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * The caller.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Admin status and group membership.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param ImportPreviewMappers  $mappers  The mappers; the register lookup is used here.
	 * @param ImportPreviewPlatform $platform The platform services; the session and the group manager are used here.
	 */
	public function __construct(ImportPreviewMappers $mappers, ImportPreviewPlatform $platform) {
		$this->registerMapper = $mappers->registerMapper;
		$this->userSession    = $platform->userSession;
		$this->groupManager   = $platform->groupManager;
	}//end __construct()

	/**
	 * Resolve the register named in the request.
	 *
	 * @param mixed $value The register reference.
	 *
	 * @return Register|null The register, or null when it resolves to nothing.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function register(mixed $value): ?Register {
		if ($value === null || $value === '') {
			return null;
		}

		try {
			return $this->registerMapper->find($value);
		} catch (Throwable $exception) {
			return null;
		}
	}//end register()

	/**
	 * Whether the current user has manage permission on a register.
	 *
	 * Default-SECURE: a register with no `manage` authorization rule can only
	 * be managed by administrators. When manage rules are present, membership
	 * of one of the listed groups grants permission (admins always pass).
	 * Mirrors `RegistersController::checkRegisterManagePermission()`.
	 *
	 * @param Register $register The register the import would write into.
	 *
	 * @return bool True when the caller may manage this register.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function mayManage(Register $register): bool {
		$user = $this->userSession->getUser();

		if ($user === null) {
			return false;
		}

		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			return true;
		}

		$authorization = $register->getAuthorization();

		if (empty($authorization) === true || isset($authorization['manage']) === false) {
			return false;
		}

		return $this->inManageGroup(user: $user, entries: $authorization['manage']);
	}//end mayManage()

	/**
	 * Whether one of the user's groups is named by the register's manage rule.
	 *
	 * A group lookup that fails is a refusal.
	 *
	 * @param IUser $user    The caller.
	 * @param mixed $entries The register's `manage` entries.
	 *
	 * @return bool True when one of the user's groups is named.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function inManageGroup(IUser $user, mixed $entries): bool {
		try {
			$userGroups = $this->groupManager->getUserGroupIds($user);
		} catch (Throwable $exception) {
			return false;
		}

		foreach ($userGroups as $groupId) {
			if ($this->entriesNameGroup(entries: $entries, groupId: $groupId) === true) {
				return true;
			}
		}

		return false;
	}//end inManageGroup()

	/**
	 * Whether any manage entry names this group.
	 *
	 * @param mixed $entries The register's `manage` entries.
	 * @param mixed $groupId One of the caller's group ids.
	 *
	 * @return bool True when an entry names the group.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function entriesNameGroup(mixed $entries, mixed $groupId): bool {
		foreach ($entries as $entry) {
			if ($this->entryNamesGroup(entry: $entry, groupId: $groupId) === true) {
				return true;
			}
		}

		return false;
	}//end entriesNameGroup()

	/**
	 * Whether one manage entry names this group, as a bare id or as `{group: id}`.
	 *
	 * @param mixed $entry   One manage entry.
	 * @param mixed $groupId One of the caller's group ids.
	 *
	 * @return bool True when the entry names the group.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function entryNamesGroup(mixed $entry, mixed $groupId): bool {
		if (is_string($entry) === true && $entry === $groupId) {
			return true;
		}

		return is_array($entry) === true && ($entry['group'] ?? null) === $groupId;
	}//end entryNamesGroup()
}//end class
