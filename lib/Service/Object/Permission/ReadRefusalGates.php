<?php

/**
 * OpenRegister read refusal gates: the final refusals checked before any grant
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\Permission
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

namespace OCA\OpenRegister\Service\Object\Permission;

use Closure;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadAsk;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Rbac\ClassificationCaller;
use OCA\OpenRegister\Service\Rbac\ClassificationReadGate;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use OCA\OpenRegister\Service\Rbac\SecondFactorReadGate;

/**
 * The refusals that no grant, administrator bypass or elevation re-opens:
 * classification, confidentiality and a missing second factor.
 *
 * Moved out of PermissionHandler without a behaviour change (#23744). The
 * caller's id and groups come in as closures, so the handler keeps one way
 * of resolving them.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class ReadRefusalGates {

	/**
	 * Constructor.
	 *
	 * @param PermissionDataServices           $data     Container and logger.
	 * @param PermissionCallerServices         $caller   The group manager, for the administrator check.
	 * @param PermissionRuleServices           $rules    The shared condition matcher.
	 * @param Closure(?string): ?string        $callerId The caller's uid, the session user when none is given.
	 * @param Closure(?string): list<string>   $groupsOf A user's groups.
	 */
	public function __construct(
		private readonly PermissionDataServices $data,
		private readonly PermissionCallerServices $caller,
		private readonly PermissionRuleServices $rules,
		private readonly Closure $callerId,
		private readonly Closure $groupsOf,
	) {
	}//end __construct()

	/**
	 * Whether the schema's classification block refuses this caller this object.
	 *
	 * Checked before any grant, so neither a schema rule, a per-object grant nor
	 * an elevation re-opens it (the refusal is final). Only an ask about one
	 * object is checked; the list path compiles the same comparison into its query.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ClassificationReadGate::withLogger is its named constructor.
	 */
	public function classificationRefuses(PermissionAsk $ask): bool {
		if ($ask->object === null
			|| is_array((new SchemaAnnotation(schema: $ask->schema, key: ClassificationScale::ANNOTATION))->value()) === false
		) {
			return false;
		}

		return ClassificationReadGate::withLogger(logger: $this->data->logger)->refusal(
			schema: $ask->schema,
			object: $ask->object,
			caller: $this->classificationCaller(ask: $ask)
		) !== null;
	}//end classificationRefuses()

	/**
	 * Why a read of this schema's objects needs a second factor this caller lacks, or null.
	 *
	 * A schema or a register holding it may require a verified second factor
	 * for reading (REQ-IHC-003). The refusal is final like classification. It
	 * applies to a read of one object and to a schema-level read alike, since it
	 * is about the caller, not the object. A container that cannot supply the
	 * gate (only a test double; the app container autowires it) declares
	 * nothing, and the read goes on to the grants.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return string|null The refusal, naming the requirement and its scope.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	public function secondFactorRefusal(PermissionAsk $ask): ?string {
		if ($ask->action !== 'read') {
			return null;
		}

		try {
			$gate = $this->data->container->get(SecondFactorReadGate::class);
		} catch (\Throwable) {
			// Autowired in every running instance; only a container double lacks it.
			return null;
		}

		if (($gate instanceof SecondFactorReadGate) === false) {
			return null;
		}

		return $gate->readRefusal(schema: $ask->schema, userId: ($this->callerId)($ask->userId));
	}//end secondFactorRefusal()

	/**
	 * Whether the schema's confidentiality block refuses this caller a read of this object.
	 *
	 * The block narrows, it never grants, so its refusal is final like the
	 * classification one. Owner and administrator pass. Only an ask about one
	 * object is checked; the list path compiles the same conditions into its query.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 * ConfidentialityReadGate keeps a request-wide set of already-logged refusals, shared by design.
	 */
	public function confidentialityRefuses(PermissionAsk $ask): bool {
		if ($ask->object === null
			|| $ask->action !== ConfidentialityReadGate::READ
			|| ConfidentialityReadGate::declares(schema: $ask->schema) === false
		) {
			return false;
		}

		$userId = ($this->callerId)($ask->userId);
		$gate   = new ConfidentialityReadGate(matcher: $this->rules->conditionMatcher, logger: $this->data->logger);

		$read = (new ConfidentialityReadAsk(schema: $ask->schema, action: $ask->action))
			->about(envelope: $ask->object->getMatchEnvelope(), owner: ($ask->objectOwner ?? $ask->object->getOwner()))
			->askedBy(userId: $userId, groups: ($this->groupsOf)($userId))
			->administrator(administrator: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $userId));

		return $gate->refuses(ask: $read);
	}//end confidentialityRefuses()

	/**
	 * The caller of a question as the classification gate sees it: user, groups, action and administrator.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return ClassificationCaller
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function classificationCaller(PermissionAsk $ask): ClassificationCaller {
		$userId = ($this->callerId)($ask->userId);

		return new ClassificationCaller(
			userId: $userId,
			groups: ($this->groupsOf)($userId),
			action: $ask->action,
			administrator: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $userId)
		);
	}//end classificationCaller()
}//end class
