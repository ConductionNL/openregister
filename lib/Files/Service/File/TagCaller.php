<?php

/**
 * The caller of a tag operation.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\IUser;
use OCP\IUserSession;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;

/**
 * Who Nextcloud judges on a tag operation, and who creates a tag for a caller without a user.
 *
 * Nextcloud refuses to create a tag without a session user, so an anonymous
 * token-authorised write (a portal upload by a visitor who is not signed in)
 * could not tag its file. For such a caller only the names on the allow-list
 * below are created, as openregister's file account: the internal object link
 * and app-named prefixes listed here in code. Any other label goes to Nextcloud
 * as before and is refused, so a request cannot mint arbitrary system tags.
 *
 * @spec openspec/changes/anonymous-write-creates-allow-listed-tags/specs/file-actions/spec.md
 */
class TagCaller {
	/**
	 * Name prefixes openregister creates for a caller without a Nextcloud user.
	 *
	 * @var list<string>
	 */
	public const ANONYMOUS_CREATABLE_PREFIXES = [
		TaggingHandler::OBJECT_TAG_PREFIX,
		'portaliq-form-field:',
	];

	/**
	 * Constructor.
	 *
	 * @param IUserSession                  $userSession      The caller whose tag rights Nextcloud decides.
	 * @param ISystemTagManager             $systemTagManager Creates the tag.
	 * @param FileOwnershipHandlerInterface $fileAccount      Openregister's file account.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ISystemTagManager $systemTagManager,
		private readonly FileOwnershipHandlerInterface $fileAccount,
	) {
	}//end __construct()

	/**
	 * The caller's Nextcloud user, or null for a caller without one.
	 *
	 * @return IUser|null The user.
	 *
	 * @spec openspec/changes/anonymous-write-creates-allow-listed-tags/specs/file-actions/spec.md
	 */
	public function user(): ?IUser {
		return $this->userSession->getUser();
	}//end user()

	/**
	 * Create a tag, as the file account when the caller has no user and the name is allow-listed.
	 *
	 * @param string $tagName    Tag name.
	 * @param bool   $visible    Whether users see it.
	 * @param bool   $assignable Whether users may assign it.
	 *
	 * @return ISystemTag The new tag.
	 *
	 * @spec openspec/changes/anonymous-write-creates-allow-listed-tags/specs/file-actions/spec.md
	 */
	public function createTag(string $tagName, bool $visible, bool $assignable): ISystemTag {
		$create = fn (): ISystemTag => $this->systemTagManager->createTag(
			tagName: $tagName,
			userVisible: $visible,
			userAssignable: $assignable
		);

		if ($this->user() !== null || self::isAllowListed(tagName: $tagName) === false) {
			return $create();
		}

		return $this->asFileAccount(create: $create);
	}//end createTag()

	/**
	 * Whether a name starts with an allow-listed prefix and has something after it.
	 *
	 * @param string $tagName Tag name.
	 *
	 * @return bool True when allow-listed.
	 *
	 * @spec openspec/changes/anonymous-write-creates-allow-listed-tags/specs/file-actions/spec.md
	 */
	public static function isAllowListed(string $tagName): bool {
		foreach (self::ANONYMOUS_CREATABLE_PREFIXES as $prefix) {
			if (str_starts_with($tagName, $prefix) === true && strlen($tagName) > strlen($prefix)) {
				return true;
			}
		}

		return false;
	}//end isAllowListed()

	/**
	 * Run a create as the file account, then hand the request back without a user.
	 *
	 * Nextcloud's session answers no user while incognito mode is on (a public
	 * or anonymous scope), even with an active user set, so incognito is lifted
	 * for the one call and restored afterwards, as is the empty subject.
	 *
	 * @param callable(): ISystemTag $create The create call.
	 *
	 * @return ISystemTag The new tag.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OC_User's incognito mode is the only switch Session::getUser() honours first.
	 */
	private function asFileAccount(callable $create): ISystemTag {
		// Resolve the account first: a throwing lookup must leave incognito as it was.
		$fileUser          = $this->fileAccount->getUser();
		$previousIncognito = \OC_User::isIncognitoMode();
		\OC_User::setIncognitoMode(false);

		try {
			$this->userSession->setVolatileActiveUser($fileUser);
			return $create();
		} finally {
			// The caller had no user, so the subject goes back to none.
			$this->userSession->setVolatileActiveUser(null);
			\OC_User::setIncognitoMode($previousIncognito);
		}
	}//end asFileAccount()
}//end class
