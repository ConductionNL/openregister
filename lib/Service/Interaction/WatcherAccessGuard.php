<?php

/**
 * WatcherAccessGuard — who may watch, list and change follows of an object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;

/**
 * The permission postures of the watcher service: signed-in caller, `update` to see
 * the list, `manage` (owner or administrator) to change somebody else's follow.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class WatcherAccessGuard {
	/**
	 * Bundle the collaborators.
	 *
	 * @param WatcherStore             $store         The schema lookups.
	 * @param WatcherCaller            $caller        The signed-in user and their groups.
	 * @param PermissionCheckInterface $permissions   The one RBAC evaluator.
	 * @param ObjectAccessInterface    $scopeResolver The one definition of "admitted unconditionally".
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function __construct(
		private readonly WatcherStore $store,
		private readonly WatcherCaller $caller,
		private readonly PermissionCheckInterface $permissions,
		private readonly ObjectAccessInterface $scopeResolver,
	) {
	}//end __construct()

	/**
	 * The calling user's uid.
	 *
	 * @return string|null The uid, or null when anonymous.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function callerUid(): ?string {
		return $this->caller->userSession->getUser()?->getUID();
	}//end callerUid()

	/**
	 * The calling uid, or a refusal.
	 *
	 * @throws NotAuthorizedException When there is no session user.
	 *
	 * @return string The uid.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function requireCaller(): string {
		$uid = $this->callerUid();
		if ($uid === null || $uid === '') {
			throw new NotAuthorizedException(message: 'Watching an object requires a signed-in user');
		}

		return $uid;
	}//end requireCaller()

	/**
	 * The object's uuid, or a refusal.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the object carries no uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function requireUuid(ObjectEntity $object): string {
		$uuid = (string)$object->getUuid();
		if ($uuid === '') {
			throw new NotAuthorizedException(message: 'This object cannot be watched');
		}

		return $uuid;
	}//end requireUuid()

	/**
	 * Whether the caller may see an object's watcher list and its count.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return boolean True when the caller has `update` on the object's schema.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function maySeeWatchers(ObjectEntity $object): bool {
		$ask = $this->updateAsk(object: $object);
		if ($ask === null) {
			return false;
		}

		try {
			return $this->permissions->hasPermission(ask: $ask);
		} catch (\Throwable $e) {
			return false;
		}
	}//end maySeeWatchers()

	/**
	 * Require `update` on the object's schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller may not update it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function requireUpdate(ObjectEntity $object): void {
		if ($this->maySeeWatchers(object: $object) === false) {
			throw new NotAuthorizedException(
				message: 'Only a user who may edit this object can see who follows it'
			);
		}
	}//end requireUpdate()

	/**
	 * Require `manage`: the object's owner, or an administrator (ADR-010 Rule 4).
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller is neither owner nor admin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function requireManage(ObjectEntity $object): void {
		if ($this->scopeResolver->admitsUnconditionally(
			userId: $this->callerUid(),
			userGroups: $this->callerGroupIds(),
			objectOwner: $object->getOwner(),
			authorization: $object->getAuthorization()
		) === false
		) {
			throw new NotAuthorizedException(
				message: 'Only the owner or an administrator may change who follows this object'
			);
		}
	}//end requireManage()

	/**
	 * The question whether the caller has `update` on the object's schema; null without a schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return PermissionAsk|null The ask, or null when the schema cannot be read.
	 */
	private function updateAsk(ObjectEntity $object): ?PermissionAsk {
		try {
			$schema = $this->store->schemaMapper->find(id: $object->getSchema(), _rbac: false, _multitenancy: false);
			return (new PermissionAsk(schema: $schema, action: 'update'))
				->askedBy(userId: null, objectOwner: $object->getOwner())
				->about(object: $object, register: null);
		} catch (\Throwable $e) {
			// No schema, no verdict, and the fail-closed answer hides the count.
			return null;
		}
	}//end updateAsk()

	/**
	 * The group ids of the signed-in caller; none without a session user.
	 *
	 * @return array<int, string> The caller's group ids.
	 */
	private function callerGroupIds(): array {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->caller->groupManager->getUserGroupIds($user);
	}//end callerGroupIds()
}//end class
