<?php

/**
 * OpenRegister condition user resolvers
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Rbac\MemberOfResolver;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Who the current user is, for the `$user`, `$user.groups` and `$memberOf`
 * tokens of a condition: the session, and optionally the group manager and
 * the memberOf resolver.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-conditional-scopes-with-dynamic-variables
 */
final class ConditionUserResolvers {
	/**
	 * Bundle the resolvers.
	 *
	 * @param IUserSession          $userSession      User session for current user context
	 * @param IGroupManager|null    $groupManager     Group manager for resolving `$user.groups` (optional)
	 * @param MemberOfResolver|null $memberOfResolver Resolves `$memberOf` (optional; without it a
	 *                                                `$memberOf` rule admits nobody)
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ?IGroupManager $groupManager = null,
		public readonly ?MemberOfResolver $memberOfResolver = null,
	) {
	}//end __construct()

	/**
	 * One supported property of the current user.
	 *
	 * @param 'uid'|'email'|'displayName'|'groups' $property A property in SUPPORTED_USER_DOT_PROPERTIES.
	 * @param LoggerInterface                      $logger   Logs a groups lookup that could not be read.
	 *
	 * @return mixed The value, or null for an anonymous principal.
	 */
	public function userProperty(string $property, LoggerInterface $logger): mixed {
		$user = $this->userSession->getUser();
		if ($user === null) {
			// Anonymous principal: no $user.* property is resolvable.
			return null;
		}

		// `default` arm omitted on purpose: the caller gates entry on the supported list.
		return match ($property) {
			'uid' => $user->getUID(),
			'email' => $user->getEMailAddress(),
			'displayName' => $user->getDisplayName(),
			'groups' => $this->groupsOf(user: $user, logger: $logger),
		};
	}//end userProperty()

	/**
	 * The current user's group IDs for `$user.groups`; empty without a group manager or when the lookup fails.
	 *
	 * @param IUser           $user   The user whose groups to resolve.
	 * @param LoggerInterface $logger Logs the empty answer.
	 *
	 * @return array<int, string> The group IDs.
	 */
	private function groupsOf(IUser $user, LoggerInterface $logger): array {
		if ($this->groupManager === null) {
			$this->warn(logger: $logger, message: '$user.groups requested but no IGroupManager available — returning empty array');
			return [];
		}

		try {
			return $this->groupManager->getUserGroupIds($user);
		} catch (Throwable $e) {
			$this->warn(logger: $logger, message: 'Failed to resolve $user.groups', error: $e);
			return [];
		}
	}//end groupsOf()

	/**
	 * Warn that the current user's groups resolve to none.
	 *
	 * @param LoggerInterface $logger  The logger.
	 * @param string          $message What happened.
	 * @param Throwable|null  $error   Why, when a lookup failed.
	 *
	 * @return void
	 */
	private function warn(LoggerInterface $logger, string $message, ?Throwable $error = null): void {
		$context = ['file' => __FILE__, 'line' => __LINE__];
		if ($error !== null) {
			$context['error'] = $error->getMessage();
		}

		$logger->warning(message: '[ConditionMatcher] ' . $message, context: $context);
	}//end warn()
}//end class
