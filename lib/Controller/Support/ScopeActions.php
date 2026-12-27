<?php

/**
 * OpenRegister Scope Actions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;

/**
 * The actions a caller holds on a schema, and the rule behind each answer.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class ScopeActions {
	/**
	 * The five canonical RBAC actions the spec defines.
	 *
	 * @var array<int, string>
	 */
	public const ACTIONS = ['read', 'create', 'update', 'delete', 'list'];

	/**
	 * What an administrator is told about each action: held by bypass, not by rule.
	 *
	 * @var array<string, mixed>
	 */
	private const ADMIN_PROVENANCE = ['granted' => true, 'source' => 'admin', 'rule' => null, 'principal' => 'admin', 'role' => null];

	/**
	 * Name the RBAC evaluator.
	 *
	 * @param PermissionHandlerInterface $permissionHandler RBAC evaluator that owns the rule chain.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		private readonly PermissionHandlerInterface $permissionHandler,
	) {
	}//end __construct()

	/**
	 * The rule behind each of this caller's answers on one schema.
	 *
	 * The verdict says WHAT the caller may do. This says WHY, per action:
	 * the register default, the schema rule, the named role, the per-object
	 * grant, or the deny that removed it. An administrator holds everything by
	 * bypass, not by rule, and saying so is more useful than naming a rule that
	 * did not decide.
	 *
	 * @param Schema      $schema Schema being reported on.
	 * @param ScopeCaller $caller The caller probed: active user (null = unauthenticated probe) and admin fact.
	 *
	 * @return array<string, array<string, mixed>> The provenance, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function provenanceFor(Schema $schema, ScopeCaller $caller): array {
		if ($caller->isAdmin === true) {
			return array_fill_keys(self::ACTIONS, self::ADMIN_PROVENANCE);
		}

		try {
			return $this->permissionHandler->provenanceFor(
				request: new ProvenanceRequest(schema: $schema, actions: self::ACTIONS, userId: $caller->userId, object: null)
			);
		} catch (\Throwable $e) {
			// The verdict already answered. A provenance that throws must
			// not take the scope list with it: a client that cannot read WHY is
			// inconvenienced, one that cannot read WHAT is broken.
			return [];
		}
	}//end provenanceFor()

	/**
	 * Probe the permission chain for every canonical action.
	 *
	 * Admin callers short-circuit to the full action vocabulary, mirroring the
	 * admin-bypass branch in `PermissionHandlerInterface::hasPermission`.
	 *
	 * @param Schema      $schema Schema being evaluated.
	 * @param ScopeCaller $caller The caller probed: active user (null = unauthenticated probe) and admin fact.
	 *
	 * @return array<int, string> Permitted action vocabulary.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function forCaller(Schema $schema, ScopeCaller $caller): array {
		if ($caller->isAdmin === true) {
			return self::ACTIONS;
		}

		return $this->grantedActions(schema: $schema, userId: $caller->userId);
	}//end forCaller()

	/**
	 * The actions the RBAC chain grants on a schema, in vocabulary order; a failing probe grants nothing.
	 *
	 * @param Schema      $schema Schema being evaluated.
	 * @param string|null $userId Active user (null = unauthenticated probe).
	 *
	 * @return array<int, string> The granted actions.
	 */
	private function grantedActions(Schema $schema, ?string $userId): array {
		$granted = [];
		foreach (self::ACTIONS as $action) {
			if ($this->isGranted(schema: $schema, ask: ['action' => $action, 'userId' => $userId]) === true) {
				$granted[] = $action;
			}
		}

		return $granted;
	}//end grantedActions()

	/**
	 * Whether the RBAC chain grants one action; a failing probe grants nothing.
	 *
	 * The owner and object stay at their null defaults: this is a schema-level probe.
	 *
	 * @param Schema                                   $schema Schema being evaluated.
	 * @param array{action: string, userId: ?string}   $ask    The action and the active user.
	 *
	 * @return bool True when granted.
	 */
	private function isGranted(Schema $schema, array $ask): bool {
		try {
			return $this->permissionHandler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: $ask['action']))
					->askedBy(userId: $ask['userId'], objectOwner: null),
				_rbac: true
			) === true;
		} catch (\Throwable $e) {
			return false;
		}
	}//end isGranted()
}//end class
