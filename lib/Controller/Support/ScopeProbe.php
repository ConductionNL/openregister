<?php

/**
 * OpenRegister scope probe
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


use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;

/**
 * Probes the RBAC chain for one caller over a catalogue of registers and
 * schemas: which actions they hold on each pair, and the rule behind each
 * answer.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class ScopeProbe {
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
	 * Constructor.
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
	 * Every (register, schema) pair the caller holds at least one action on.
	 *
	 * @param array{registers: Register[], schemas: Schema[]} $catalogue The registers and schemas reported on.
	 * @param ScopeCaller                                     $caller    The caller probed.
	 *
	 * @return array<int, array<string, mixed>> The scope entries.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function scopesFor(array $catalogue, ScopeCaller $caller): array {
		$scopes = [];
		foreach ($catalogue['registers'] as $reg) {
			foreach ($catalogue['schemas'] as $sch) {
				$scope = $this->scopeFor(pair: ['register' => $reg, 'schema' => $sch], caller: $caller);
				if ($scope !== null) {
					$scopes[] = $scope;
				}
			}
		}

		return $scopes;
	}//end scopesFor()

	/**
	 * The scope entry for one pair, or null when the schema is not in the register or nothing is held.
	 *
	 * `actions` keeps its shape, exactly. Every feature gate in the fleet reads
	 * it as a list of strings, and provenance is added BESIDE it rather than
	 * inside it so none of them has to change to keep working.
	 *
	 * @param array{register: Register, schema: Schema} $pair   The register and the schema.
	 * @param ScopeCaller                              $caller The caller probed.
	 *
	 * @return array<string, mixed>|null The scope entry, or null.
	 */
	private function scopeFor(array $pair, ScopeCaller $caller): ?array {
		$schema = $pair['schema'];
		if (in_array($schema->getId(), ($pair['register']->getSchemas() ?? []), false) === false) {
			return null;
		}

		$actions = $this->collectActionsForUser(schema: $schema, caller: $caller);
		if ($actions === []) {
			return null;
		}

		$provenance = $this->provenanceFor(schema: $schema, caller: $caller);
		return ['register' => $pair['register']->getSlug(), 'schema' => $schema->getSlug(), 'actions' => $actions, 'provenance' => $provenance];
	}//end scopeFor()

	/**
	 * The rule behind each of this caller's answers on one schema.
	 *
	 * The verdict says WHAT the caller may do. This says WHY, per action:
	 * the register default, the schema rule, the named role, the per-object
	 * grant, or the deny that removed it.
	 *
	 * An administrator holds everything by bypass, not by rule, and saying
	 * so is more useful than naming a rule that did not decide. A report
	 * that invented a rule here would send somebody looking for it.
	 *
	 * @param Schema      $schema Schema being reported on.
	 * @param ScopeCaller $caller The caller probed: active user (null = unauthenticated probe) and admin fact.
	 *
	 * @return array<string, array<string, mixed>> The provenance, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceFor(Schema $schema, ScopeCaller $caller): array {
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
	private function collectActionsForUser(Schema $schema, ScopeCaller $caller): array {
		if ($caller->isAdmin === true) {
			return self::ACTIONS;
		}

		return $this->grantedActions(schema: $schema, userId: $caller->userId);
	}//end collectActionsForUser()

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
			// The owner and object stay at their null defaults: this is a schema-level probe.
			$ask = (new PermissionAsk(schema: $schema, action: $action))->askedBy(userId: $userId, objectOwner: null);
			if ($this->allows(ask: $ask) === true) {
				$granted[] = $action;
			}
		}

		return $granted;
	}//end grantedActions()

	/**
	 * Whether the RBAC chain grants one schema-level ask; a failing probe grants nothing.
	 *
	 * @param PermissionAsk $ask The schema, action and asking user.
	 *
	 * @return bool True when granted.
	 */
	private function allows(PermissionAsk $ask): bool {
		try {
			return $this->permissionHandler->hasPermission(ask: $ask, _rbac: true) === true;
		} catch (\Throwable $e) {
			return false;
		}
	}//end allows()
}//end class
