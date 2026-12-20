<?php

/**
 * ConditionUserTokens — resolves the `$user.<property>` tokens of a match condition.
 *
 * Split out of {@see ConditionMatcher}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * Resolves `$user.uid`, `$user.email`, `$user.displayName` and `$user.groups` for the current session.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-conditional-scopes-with-dynamic-variables
 */
class ConditionUserTokens {
	/**
	 * Supported `$user.<property>` dot-path tokens.
	 *
	 * Any `$user.<X>` token NOT present in this list is treated as an
	 * unknown variable: it resolves to `null` and a warning is logged.
	 * This closes the silent-deny gap documented in the Wave-11.5 audit
	 * (`/tmp/wave11-or-engine-primitives.md` Section B4) where dotted-path
	 * references like `$user.uid` fell through `resolveDynamicValue` as
	 * literal strings and silently never matched.
	 *
	 * Keep this list in sync with {@see resolve()}.
	 *
	 * @var string[]
	 */
	private const SUPPORTED_USER_DOT_PROPERTIES = [
		'uid',
		'email',
		'displayName',
		'groups',
	];

	/**
	 * Constructor.
	 *
	 * @param ConditionUserResolvers $users  The session and the optional group manager.
	 * @param LoggerInterface        $logger Logs unknown tokens and failed group lookups.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConditionUserResolvers $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve a dotted `$user.<property>` token.
	 *
	 * Supports:
	 *  - `$user.uid`          → current user's UID (same as bare `$user`/`$userId`)
	 *  - `$user.email`        → primary email address (null if none)
	 *  - `$user.displayName`  → display name (falls back to UID)
	 *  - `$user.groups`       → array of group IDs the user belongs to
	 *
	 * Unknown properties return `null` and log a warning. A `null` resolved
	 * value causes the match clause to fail (deny), which closes the silent
	 * pass-through that earlier let `$user.unknownThing` be compared as a
	 * literal string. See Wave-11.5 audit Section B4 / Wave-12 Fix 4.
	 *
	 * @param string $property The property after the dot (e.g. `uid`).
	 * @param string $originalToken The full token (e.g. `$user.uid`) for log context.
	 *
	 * @return mixed Resolved value, or `null` if unsupported / no user.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-conditional-scopes-with-dynamic-variables
	 */
	public function resolve(string $property, string $originalToken): mixed {
		if (in_array($property, self::SUPPORTED_USER_DOT_PROPERTIES, true) === false) {
			$this->logUnknownUserToken(originalToken: $originalToken);
			return null;
		}

		$user = $this->users->userSession->getUser();
		if ($user === null) {
			// Anonymous principal: no $user.* property is resolvable.
			return null;
		}

		return $this->userProperty(user: $user, property: $property);
	}//end resolve()

	/**
	 * One supported property of the current user.
	 *
	 * @param IUser                               $user     The current user.
	 * @param 'uid'|'email'|'displayName'|'groups' $property A property in SUPPORTED_USER_DOT_PROPERTIES.
	 *
	 * @return mixed
	 */
	private function userProperty(IUser $user, string $property): mixed {
		// `default` arm omitted on purpose: SUPPORTED_USER_DOT_PROPERTIES
		// gates entry; anything else returned earlier via the in_array check.
		return match ($property) {
			'uid' => $user->getUID(),
			'email' => $user->getEMailAddress(),
			'displayName' => $user->getDisplayName(),
			'groups' => $this->resolveUserGroups(user: $user),
		};
	}//end userProperty()

	/**
	 * Warn about a `$user.<property>` token outside the supported set; it resolves to null (deny).
	 *
	 * @param string $originalToken The token as written.
	 *
	 * @return void
	 */
	private function logUnknownUserToken(string $originalToken): void {
		$this->logger->warning(
			message: '[ConditionMatcher] Unknown $user.<property> dotted token — returning null (deny)',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'token' => $originalToken,
				'supported' => self::SUPPORTED_USER_DOT_PROPERTIES,
			]
		);
	}//end logUnknownUserToken()

	/**
	 * Resolve the current user's group IDs for `$user.groups`.
	 *
	 * Falls back to an empty array when no GroupManager was injected (e.g.
	 * tests that constructed the matcher with the legacy 4-arg signature).
	 *
	 * @param IUser $user The user whose groups to resolve.
	 *
	 * @return array<int, string> The group IDs.
	 */
	private function resolveUserGroups(IUser $user): array {
		if ($this->users->groupManager === null) {
			$this->logger->warning(
				message: '[ConditionMatcher] $user.groups requested but no IGroupManager available — returning empty array',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}

		try {
			return $this->users->groupManager->getUserGroupIds($user);
		} catch (\Throwable $e) {
			$this->logGroupLookupFailure(error: $e);
			return [];
		}
	}//end resolveUserGroups()

	/**
	 * Warn that the current user's groups could not be read; they resolve to none.
	 *
	 * @param \Throwable $error Why they could not be read.
	 *
	 * @return void
	 */
	private function logGroupLookupFailure(\Throwable $error): void {
		$this->logger->warning(
			message: '[ConditionMatcher] Failed to resolve $user.groups',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
	}//end logGroupLookupFailure()
}//end class
