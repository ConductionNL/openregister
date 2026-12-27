<?php

/**
 * Who may read an object that Context Chat would index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the reader list of a publicly readable object, fail-closed.
 *
 * An object is only offered to Context Chat when its schema lets the public
 * group read it. Its audience is the group-scoped reader list when the schema
 * names groups, else every user the instance has seen; Context Chat reads an
 * empty audience as "remove", so a broadcast object needs the full list.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatAudience {
	/**
	 * Request-scoped cache of "seen" (logged in at least once) user ids,
	 * used as the broadcast audience for a publicly-readable object whose
	 * authorization does not name specific groups. Populated lazily.
	 *
	 * @var string[]|null
	 */
	private ?array $seenUserIdsCache = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectAccessInterface $permissionHandler The RBAC evaluator.
	 * @param IUserManager          $userManager       Enumerates the seen users for a broadcast audience.
	 * @param LoggerInterface       $logger            Logs a failed user enumeration.
	 */
	public function __construct(
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Determine whether the `public` group would be granted `read` on this
	 * object under the schema's currently-resolved authorization — the
	 * living equivalent of the removed `@self.published` predicate — and,
	 * when so, resolve the audience of user ids Context Chat should grant
	 * access to for this content item.
	 *
	 * @param ObjectEntity $object The object being evaluated.
	 * @param Schema $schema The object's schema.
	 *
	 * @return string[]|null The audience (non-empty list of user ids), or null when not publicly readable.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	public function publicReaders(ObjectEntity $object, Schema $schema): ?array {
		if ($this->isPubliclyReadable(object: $object, schema: $schema) === false) {
			return null;
		}

		// Prefer a concrete, group-scoped reader list when the schema names
		// specific groups; fall back to every seen user for a genuinely
		// open/broadcast schema (Context Chat's ContentItem::$users contract
		// requires a non-empty audience — an empty list is interpreted as
		// "remove from the knowledge base").
		$readers = $this->permissionHandler->getReadableByUsers(object: $object);
		if ($readers !== []) {
			return $readers;
		}

		return $this->allSeenUserIds();
	}//end publicReaders()

	/**
	 * Whether the `public` group is granted `read` on this object under the schema's
	 * currently-resolved authorization. An unresolvable authorization counts as not
	 * readable (fail-closed).
	 *
	 * @param ObjectEntity $object The object being evaluated.
	 * @param Schema       $schema The object's schema.
	 *
	 * @return bool True when the public group may read the object.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	private function isPubliclyReadable(ObjectEntity $object, Schema $schema): bool {
		try {
			$authorization = $this->permissionHandler->resolveAuthorization(schema: $schema, object: $object);
		} catch (AuthorizationUnresolvableException $e) {
			// Fail-closed: an unresolvable authorization must never submit.
			return false;
		}

		return $this->permissionHandler->hasGroupPermission(
			request: (new GroupRuleRequest(authorization: $authorization, action: 'read'))
				->forGroup(groupId: 'public', userGroup: null)
				->onObject(data: $object->getMatchEnvelope(), organisation: $object->getOrganisation())
		);
	}//end isPubliclyReadable()

	/**
	 * Lazily resolve and cache every "seen" (previously logged in) user id
	 * on this instance, for the broadcast-audience fallback.
	 *
	 * @return string[] User ids.
	 */
	private function allSeenUserIds(): array {
		if ($this->seenUserIdsCache === null) {
			$this->seenUserIdsCache = $this->enumerateSeenUserIds();
		}

		return $this->seenUserIdsCache;
	}//end allSeenUserIds()

	/**
	 * Every "seen" (previously logged in) user id on this instance; an empty list
	 * when the enumeration fails, which is logged.
	 *
	 * @return string[] User ids.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	private function enumerateSeenUserIds(): array {
		$userIds = [];
		try {
			$this->userManager->callForSeenUsers(
				function (IUser $user) use (&$userIds): bool {
					$userIds[] = $user->getUID();
					// True keeps callForSeenUsers going; false would stop it.
					return true;
				}
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ContextChatSubmissionListener] Failed to enumerate seen users for broadcast audience',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return $userIds;
	}//end enumerateSeenUserIds()

}//end class
