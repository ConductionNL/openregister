<?php

/**
 * AlwaysMatchOverride: who may release a detection an always rule pre-set to redact.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\AlwaysMatchOverrideInterface;
use OCA\OpenRegister\Kernel\Contracts\ReviewPolicyInterface;
use OCP\IGroupManager;

/**
 * Refuses releasing an always-rule match unless a supervisor or administrator gives a reason.
 *
 * A relation whose `policyMatch` names a rule that is (still) on the always
 * list may be set to release only by an administrator or a member of one of
 * the review policy's supervisor groups, and only with a non-empty
 * `decisionNote`. Anyone may keep or set it to redact. A relation without a
 * policy match, or whose rule is gone from the always list, is not guarded.
 * There is no setting that lets the never list or a reviewer win.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
class AlwaysMatchOverride implements AlwaysMatchOverrideInterface {

	/**
	 * The refusal's error code.
	 */
	public const ERROR = 'policy-always-match';

	/**
	 * Constructor.
	 *
	 * @param PolicyIndexCache $cache        The term lists of this process.
	 * @param IGroupManager    $groupManager Group membership and the administrator check.
	 */
	public function __construct(
		private readonly PolicyIndexCache $cache,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The refusal for this change, or null when it may go ahead.
	 *
	 * @param string|null           $policyMatch The uuid of the rule that pre-set the relation, null when none did.
	 * @param array<string, mixed>  $fields      The decision fields of the body (`decision`, `skipAnonymization`, ...).
	 * @param string|null           $note        The decider's note, trimmed; null when none.
	 * @param string                $actorId     The deciding user.
	 * @param ReviewPolicyInterface $policy      The review policy of the relation's subject (its supervisor groups).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function refusal(?string $policyMatch, array $fields, ?string $note, string $actorId, ReviewPolicyInterface $policy): ?array {
		$ruleUuid = (string) $policyMatch;
		if ($ruleUuid === '' || self::releases(fields: $fields) === false) {
			return null;
		}

		$rule = $this->cache->index()->find(uuid: $ruleUuid);
		if ($rule === null || $rule->list !== TermRule::LIST_ALWAYS) {
			return null;
		}

		$mayOverride = $this->mayOverride(actorId: $actorId, policy: $policy);
		if ($mayOverride === true && $note !== null && $note !== '') {
			return null;
		}

		$needs = 'reason';
		if ($mayOverride === false) {
			$needs = 'supervisor';
		}

		return [
			'error' => self::ERROR,
			'rule' => $rule->uuid,
			'ruleSlug' => $rule->slug,
			'needs' => $needs,
			'message' => 'This occurrence matches an always-redact rule; only a supervisor or administrator may release it, with a reason.',
		];
	}//end refusal()

	/**
	 * Whether the fields set the relation to release.
	 *
	 * @param array<string, mixed> $fields The decision fields.
	 *
	 * @return bool
	 */
	private static function releases(array $fields): bool {
		if (array_key_exists('decision', $fields) === true) {
			return $fields['decision'] === PolicyMatch::DECISION_RELEASE;
		}

		return ($fields['skipAnonymization'] ?? null) === true;
	}//end releases()

	/**
	 * Whether the actor is an administrator or in one of the policy's supervisor groups.
	 *
	 * @param string                $actorId The deciding user.
	 * @param ReviewPolicyInterface $policy  The review policy.
	 *
	 * @return bool
	 */
	private function mayOverride(string $actorId, ReviewPolicyInterface $policy): bool {
		if ($this->groupManager->isAdmin($actorId) === true) {
			return true;
		}

		foreach ($policy->getSupervisors() as $group) {
			if ($this->groupManager->isInGroup($actorId, $group) === true) {
				return true;
			}
		}

		return false;
	}//end mayOverride()
}//end class
