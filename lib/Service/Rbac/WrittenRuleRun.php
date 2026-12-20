<?php

/**
 * One reading of the caller's written rule for a verb, during an access review.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;

/**
 * The permission handler, the schema, the verb and the record a written rule
 * is read for, and the check whether that rule admits the caller. Built and
 * consumed by AccessReviewGate only; it never leaves that class.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class WrittenRuleRun {
	/**
	 * Set the fields.
	 *
	 * @param PermissionHandlerInterface $handler The permission handler.
	 * @param Schema                     $schema  The schema.
	 * @param string                     $action  The verb.
	 * @param ObjectEntity|null          $object  The record, or null for a schema-level question.
	 */
	public function __construct(
		public readonly PermissionHandlerInterface $handler,
		public readonly Schema $schema,
		public readonly string $action,
		public readonly ?ObjectEntity $object,
	) {
	}//end __construct()

	/**
	 * Whether a written entry of the verb admits the caller; an enforced deny still refuses.
	 *
	 * The verb's own list must be written and non-empty, and one of its entries must admit
	 * the caller on its own (for `authenticated` or one of the caller's groups). Only then
	 * is `hasPermission()` asked.
	 *
	 * @param GrantCaller $caller The caller (null uid for nobody) and the caller's group ids.
	 *
	 * @return bool True when a written entry admits the caller.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function admits(GrantCaller $caller): bool {
		$ownList = $this->ownRuleList();
		if ($ownList === [] || $this->aGroupAdmits(ownList: $ownList, caller: $caller) === false) {
			return false;
		}

		return $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $this->schema, action: $this->action))
				->askedBy(userId: $caller->userId, objectOwner: $this->object?->getOwner())
				->about(object: $this->object, register: null)
		);
	}//end admits()

	/**
	 * The action's own rule list, as a one-action block; empty when the rules cannot admit.
	 *
	 * @return array<string, array> [$action => rules], or [] when nothing could admit.
	 */
	private function ownRuleList(): array {
		$action = $this->action;
		try {
			$resolved = $this->handler->resolveAuthorization(schema: $this->schema, object: $this->object);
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
	 * @param array<string, array> $ownList [$action => rules].
	 * @param GrantCaller          $caller  The caller and the caller's group ids.
	 *
	 * @return bool True at the first group the block admits.
	 */
	private function aGroupAdmits(array $ownList, GrantCaller $caller): bool {
		foreach (['authenticated', ...$caller->userGroups] as $groupId) {
			$request = $this->groupRequest(ownList: $ownList, caller: $caller)->forGroup(groupId: (string)$groupId, userGroup: null);
			if ($this->handler->hasGroupPermission(request: $request) === true) {
				return true;
			}
		}

		return false;
	}//end aGroupAdmits()

	/**
	 * The one-action block asked for the caller on this record, before its group is set.
	 *
	 * @param array<string, array> $ownList [$action => rules].
	 * @param GrantCaller          $caller  The caller.
	 *
	 * @return GroupRuleRequest The request.
	 */
	private function groupRequest(array $ownList, GrantCaller $caller): GroupRuleRequest {
		return (new GroupRuleRequest(authorization: $ownList, action: (string)array_key_first($ownList)))
			->forUser(userId: $caller->userId, objectOwner: null)
			->onObject(data: $this->object?->getMatchEnvelope(), organisation: $this->object?->getOrganisation());
	}//end groupRequest()
}//end class
