<?php

/**
 * Writes one object's own deny list, as its owner or an administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\IUser;
use OCP\IUserManager;

/**
 * The one write path of an object's `deny` key.
 *
 * `@self.authorization` stays server-managed on every other path. This route
 * writes only the deny list, and only for the owner or an administrator, the
 * same people who may set the object's scope: a deny on one object can only
 * take a verb away, never give one. The block is checked by the same validator
 * a schema save uses (a grant and a deny of one verb for one principal, a deny
 * of `manage` that leaves nobody holding it), and every change leaves an audit
 * entry. A deny may not name a principal the owner holds (`authenticated`,
 * their own account, one of their groups): a deny is not overridden, so such a
 * list would lock the owner out of the record and out of this route, leaving
 * only an administrator to undo it. The last manager is never denied.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
 */
final class ObjectDenyWriter {

	/**
	 * The shape of a verb name, as the deny resolver reads one.
	 *
	 * @var string
	 */
	private const VERB_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

	/**
	 * The contradictions a block may not hold, judged with the same deny resolver.
	 *
	 * @var AuthorizationDenyValidator
	 */
	private readonly AuthorizationDenyValidator $validator;

	/**
	 * Constructor.
	 *
	 * @param ObjectGrantRecords    $records The authorization writer and the owner/admin check.
	 * @param ObjectSharingContext  $context The caller, the groups and the auditor.
	 * @param DenyResolverInterface $denies  The one reader of the deny grammar.
	 * @param IUserManager          $users   Resolves the owner, for the principals they hold.
	 */
	public function __construct(
		private readonly ObjectGrantRecords $records,
		private readonly ObjectSharingContext $context,
		private readonly DenyResolverInterface $denies,
		private readonly IUserManager $users,
	) {
		$this->validator = new AuthorizationDenyValidator(denyResolver: $denies);
	}//end __construct()

	/**
	 * Replace the object's own deny list; an empty list removes it.
	 *
	 * @param RegisterSchema                  $table  The register and schema the object lives in.
	 * @param ObjectEntity                    $object The object.
	 * @param array<mixed, mixed>             $deny   The deny list: verb => principals.
	 *
	 * @throws NotAuthorizedException When the caller is neither owner nor administrator.
	 * @throws InvalidArgumentException When the list is malformed or contradicts the block.
	 *
	 * @return array<string, array<int, string>> The deny list as stored.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
	 */
	public function setDeny(RegisterSchema $table, ObjectEntity $object, array $deny): array {
		$this->requireOwnerOrAdmin(object: $object);
		$list = self::normalised(deny: $deny);
		$this->refuseDenyingTheOwner(object: $object, list: $list);

		$before = self::listOf(block: ($object->getAuthorization() ?? []));
		$block  = $this->validatedBlock(object: $object, list: $list);

		$this->records->authorizationWriter->writeAuthorizationBlock(
			table: $table,
			assignment: new AuthorizationAssignment(objectUuid: (string)$object->getUuid(), block: $block)
		);
		$this->context->auditor?->recordDeny(object: $object, before: $before, after: $list);

		return $list;
	}//end setDeny()

	/**
	 * The object's authorization block with its deny list replaced, once it passes validation.
	 *
	 * @param ObjectEntity                    $object The object.
	 * @param array<string, array<int,string>> $list   The deny list as it will be stored.
	 *
	 * @throws InvalidArgumentException When the block contradicts itself.
	 *
	 * @return array<string, mixed>
	 */
	private function validatedBlock(ObjectEntity $object, array $list): array {
		$block = ($object->getAuthorization() ?? []);
		unset($block['deny']);
		if ($list !== []) {
			$block['deny'] = $list;
		}

		$findings = $this->validator->findings(authorization: $block, subject: 'object "' . $object->getUuid() . '"');
		if ($findings !== []) {
			throw new InvalidArgumentException(implode(' ', $findings));
		}

		return $block;
	}//end validatedBlock()

	/**
	 * The deny list as stored: each verb a list of non-empty principal names.
	 *
	 * @param array<mixed, mixed> $deny The list as asked.
	 *
	 * @throws InvalidArgumentException When a verb or a principal is not one.
	 *
	 * @return array<string, array<int, string>> The list.
	 */
	private static function normalised(array $deny): array {
		$list = [];
		foreach ($deny as $verb => $principals) {
			if (is_string($verb) === false || preg_match(self::VERB_PATTERN, $verb) !== 1) {
				throw new InvalidArgumentException('A deny names a verb such as "read" for each list of principals');
			}

			self::assertPrincipals(verb: $verb, principals: $principals);
			if ($principals !== []) {
				$list[$verb] = array_values(array_unique($principals));
			}
		}

		return $list;
	}//end normalised()

	/**
	 * Refuse principals that are not a list of names.
	 *
	 * @param string $verb       The verb they are denied.
	 * @param mixed  $principals The principals as asked.
	 *
	 * @throws InvalidArgumentException When they are not a list of non-empty names.
	 *
	 * @return void
	 */
	private static function assertPrincipals(string $verb, mixed $principals): void {
		if (is_array($principals) === false || array_is_list($principals) === false) {
			throw new InvalidArgumentException('The deny of "' . $verb . '" must be a list of principals');
		}

		foreach ($principals as $principal) {
			if (self::isPrincipalName(principal: $principal) === false) {
				throw new InvalidArgumentException('The deny of "' . $verb . '" names a principal that is not a name');
			}
		}
	}//end assertPrincipals()

	/**
	 * Whether a deny entry is a principal name: a non-blank string.
	 *
	 * @param mixed $principal The entry.
	 *
	 * @return bool True for a name.
	 */
	private static function isPrincipalName(mixed $principal): bool {
		return is_string($principal) === true && trim($principal) !== '';
	}//end isPrincipalName()

	/**
	 * Refuse a list that names a principal the object's owner holds.
	 *
	 * @param ObjectEntity                       $object The object.
	 * @param array<string, array<int, string>> $list   The deny list.
	 *
	 * @throws InvalidArgumentException When an entry reaches the owner.
	 *
	 * @return void
	 */
	private function refuseDenyingTheOwner(ObjectEntity $object, array $list): void {
		$owner = (string)($object->getOwner() ?? '');
		if ($owner === '' || $list === []) {
			return;
		}

		$principals = $this->ownerPrincipals(owner: $owner);
		$this->refuseNaming(list: $list, principals: $principals);
	}//end refuseDenyingTheOwner()

	/**
	 * The principals the owner is reached through: the account and its groups.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return array<int, string> The principals.
	 */
	private function ownerPrincipals(string $owner): array {
		$user   = $this->users->get($owner);
		$groups = [];
		if ($user !== null) {
			$groups = $this->context->groupManager->getUserGroupIds($user);
		}

		return $this->denies->principalsFor(userId: $owner, userGroups: $groups);
	}//end ownerPrincipals()

	/**
	 * Refuses a deny list that names any of the owner's principals.
	 *
	 * @param array<string, list<mixed>> $list       The deny list, per verb.
	 * @param array<int, string>         $principals The owner's principals.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an entry reaches the owner.
	 */
	private function refuseNaming(array $list, array $principals): void {
		foreach ($list as $verb => $entries) {
			foreach ($entries as $entry) {
				$named = $this->denies->entryNames(entry: $entry, principals: $principals);
				if ($named !== null) {
					throw new InvalidArgumentException(
						'The deny of "' . $verb . '" reaches the owner through "' . $named
						. '": a record keeps the person who manages it. Deny the groups or accounts to keep out instead.'
					);
				}
			}
		}
	}//end refuseNaming()

	/**
	 * The deny list a block holds, as a list.
	 *
	 * @param array<string, mixed> $block The authorization block.
	 *
	 * @return array<string, array<int, string>> The list.
	 */
	private static function listOf(array $block): array {
		$deny = ($block['deny'] ?? []);
		if (is_array($deny) === false) {
			return [];
		}

		return $deny;
	}//end listOf()

	/**
	 * Refuse a caller who is neither the owner nor an administrator.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller may not change the object's deny list.
	 *
	 * @return void
	 */
	private function requireOwnerOrAdmin(ObjectEntity $object): void {
		$user = $this->context->userSession->getUser();
		if ($this->records->scopeResolver->admitsUnconditionally(
			userId: $user?->getUID(),
			userGroups: $this->groupsOf(user: $user),
			objectOwner: $object->getOwner(),
			authorization: $object->getAuthorization()
		) === false
		) {
			throw new NotAuthorizedException(message: 'Only the owner or an administrator may change the deny list of this object');
		}
	}//end requireOwnerOrAdmin()

	/**
	 * The group ids of the caller, none for an anonymous caller.
	 *
	 * @param IUser|null $user The caller, or null when nobody is signed in.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function groupsOf(?IUser $user): array {
		if ($user === null) {
			return [];
		}

		return $this->context->groupManager->getUserGroupIds($user);
	}//end groupsOf()
}//end class
