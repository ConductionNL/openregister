<?php

/**
 * The `resolveUser` mapping function: a person's address or name to their account.
 *
 * A source names people by what it knows of them: an email address, a display
 * name, sometimes the account id itself. A mapping that writes an assignee or
 * an author needs the Nextcloud account. Without this function each sync kept
 * its own user map in code.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IUser;
use OCP\IUserManager;

/**
 * Resolves an account id, email address or display name to one account id.
 *
 * Tried in that order. Each step answers only when exactly one enabled
 * account matches: a name two colleagues share resolves to nobody rather than
 * to whichever account the directory lists first, because a wrong assignee is
 * worse than an empty one.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */
class MappingUserResolver {

	/**
	 * The most display-name candidates read per lookup.
	 *
	 * @var integer
	 */
	private const DISPLAY_NAME_LIMIT = 25;

	/**
	 * Constructor.
	 *
	 * @param IUserManager $users The account directory.
	 */
	public function __construct(
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * The account id a value names, else the fallback.
	 *
	 * @param mixed $value    An account id, email address or display name.
	 * @param mixed $fallback What to answer when no single account matches; null by default.
	 *
	 * @return mixed The account id, or the fallback.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 */
	public function resolve(mixed $value, mixed $fallback=null): mixed {
		if (is_scalar($value) === false || trim((string)$value) === '') {
			return $fallback;
		}

		$needle = trim((string)$value);
		$user   = $this->users->get($needle);
		if ($user !== null && $user->isEnabled() === true) {
			return $user->getUID();
		}

		return $this->single(users: $this->users->getByEmail($needle))
			?? $this->single(users: $this->byDisplayName(name: $needle))
			?? $fallback;
	}//end resolve()

	/**
	 * The e-mail address of an account, else null.
	 *
	 * The way back from an account to the address another system knows a person
	 * by, such as Jira's user search. An unknown account, a disabled one, or one
	 * without an address answers null rather than failing the mapping.
	 *
	 * @param mixed $uid The account id.
	 *
	 * @return string|null The e-mail address.
	 *
	 * @spec openspec/changes/mapping-user-email/specs/flow-expression-extensions/spec.md
	 */
	public function email(mixed $uid): ?string {
		$email = trim((string)$this->enabledUser(uid: $uid)?->getEMailAddress());

		if ($email === '') {
			return null;
		}

		return $email;
	}//end email()

	/**
	 * The enabled account an id names, else null.
	 *
	 * @param mixed $uid The account id.
	 *
	 * @return IUser|null The account.
	 */
	private function enabledUser(mixed $uid): IUser|null {
		if (is_scalar($uid) === false || trim((string)$uid) === '') {
			return null;
		}

		$user = $this->users->get(trim((string)$uid));
		if ($user === null || $user->isEnabled() === false) {
			return null;
		}

		return $user;
	}//end enabledUser()

	/**
	 * The accounts whose display name equals a name, ignoring case.
	 *
	 * @param string $name The display name.
	 *
	 * @return array<int, IUser> The accounts.
	 */
	private function byDisplayName(string $name): array {
		$wanted = mb_strtolower($name);

		return array_values(
			array_filter(
				$this->users->searchDisplayName($name, self::DISPLAY_NAME_LIMIT),
				static fn (IUser $user): bool => mb_strtolower($user->getDisplayName()) === $wanted
			)
		);
	}//end byDisplayName()

	/**
	 * The id of the one enabled account in a list, or null when there is none or more than one.
	 *
	 * @param array<int, IUser> $users The accounts.
	 *
	 * @return string|null The account id.
	 */
	private function single(array $users): ?string {
		$enabled = array_values(array_filter($users, static fn (IUser $user): bool => $user->isEnabled() === true));
		if (count($enabled) !== 1) {
			return null;
		}

		return $enabled[0]->getUID();
	}//end single()
}//end class
