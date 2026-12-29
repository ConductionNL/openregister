<?php

/**
 * Whether a schema's written rule list admits the caller.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * Reads one verb's own written rule list and asks the permission handler whether it admits the caller.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class WrittenRuleAdmission {

	/**
	 * Constructor.
	 *
	 * @param CallerContext $caller The calling principal and its groups.
	 */
	public function __construct(
		private readonly CallerContext $caller,
	) {
	}//end __construct()

	/**
	 * Whether a written entry of the verb's own list admits the caller, and no enforced deny refuses.
	 *
	 * @param WrittenRuleRun $run The handler, the schema, the verb and the record.
	 *
	 * @return bool True when the caller is admitted.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function admits(WrittenRuleRun $run): bool {
		$ownList = $this->ownRuleList(run: $run);
		if ($ownList === [] || $this->aGroupAdmits(run: $run, ownList: $ownList) === false) {
			return false;
		}

		return $run->handler->hasPermission(
			ask: (new PermissionAsk(schema: $run->schema, action: $run->action))
				->askedBy(userId: $this->callerUid(), objectOwner: $run->object?->getOwner())
				->about(object: $run->object, register: null)
		);
	}//end admits()

	/**
	 * The action's own rule list, as a one-action block; empty when the rules cannot admit.
	 *
	 * @param WrittenRuleRun $run The handler, the schema, the verb and the record (null for a schema-level question).
	 *
	 * @return array<string, array> [$action => rules], or [] when nothing could admit.
	 */
	private function ownRuleList(WrittenRuleRun $run): array {
		$action = $run->action;
		try {
			$resolved = $run->handler->resolveAuthorization(schema: $run->schema, object: $run->object);
		} catch (\Throwable $e) {
			// Fail closed: rules nobody could resolve admit nobody.
			return [];
		}

		if (is_array($resolved) === false || empty($resolved[$action]) === true || is_array($resolved[$action]) === false) {
			return [];
		}

		return [$action => $resolved[$action]];
	}//end ownRuleList()

	/**
	 * Whether the caller's groups (authenticated first) are named by the one-action block.
	 *
	 * @param WrittenRuleRun       $run     The handler and the record (null for a schema-level question).
	 * @param array<string, array> $ownList [$action => rules].
	 *
	 * @return bool True at the first group the block admits.
	 */
	private function aGroupAdmits(WrittenRuleRun $run, array $ownList): bool {
		foreach (['authenticated', ...$this->callerGroups()] as $groupId) {
			$request = $this->groupRequest(run: $run, ownList: $ownList)->forGroup(groupId: (string)$groupId, userGroup: null);
			if ($run->handler->hasGroupPermission(request: $request) === true) {
				return true;
			}
		}

		return false;
	}//end aGroupAdmits()

	/**
	 * The rule request that asks whether a group admits the caller; the caller adds the group.
	 *
	 * @param WrittenRuleRun       $run     The handler and the record (null for a schema-level question).
	 * @param array<string, array> $ownList [$action => rules].
	 *
	 * @return GroupRuleRequest
	 */
	private function groupRequest(WrittenRuleRun $run, array $ownList): GroupRuleRequest {
		$object = $run->object;

		return (new GroupRuleRequest(authorization: $ownList, action: (string)array_key_first($ownList)))
			->forUser(userId: $this->callerUid(), objectOwner: null)
			->onObject(data: $object?->getMatchEnvelope(), organisation: $object?->getOrganisation());
	}//end groupRequest()

	/**
	 * The caller's group ids.
	 *
	 * @return string[] The groups, empty when anonymous.
	 */
	private function callerGroups(): array {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->caller->groupManager->getUserGroupIds($user);
	}//end callerGroups()

	/**
	 * The current caller's uid.
	 *
	 * @return string|null The uid, or null when anonymous.
	 */
	private function callerUid(): ?string {
		return $this->caller->userSession->getUser()?->getUID();
	}//end callerUid()
}//end class
