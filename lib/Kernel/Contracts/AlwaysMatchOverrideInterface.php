<?php

/**
 * AlwaysMatchOverrideInterface: who may release a detection an always rule pre-set to redact.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Refuses releasing an always-rule match unless a supervisor or administrator gives a reason.
 *
 * A relation decision (Processes) asks this before it writes; the term lists
 * belong to Configuration, which binds its AlwaysMatchOverride to this
 * contract (ADR-013).
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
interface AlwaysMatchOverrideInterface {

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
	public function refusal(?string $policyMatch, array $fields, ?string $note, string $actorId, ReviewPolicyInterface $policy): ?array;
}//end interface
