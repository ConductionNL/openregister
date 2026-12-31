<?php

/**
 * AlwaysMatchRelease: the change a relation decision makes to a relation an always rule pre-set.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/redaction-policy/spec.md#requirement-always-and-never-redact-term-lists-apply-on-every-detection-path-req-rpd-001-carried-from-filinq-entity-publication-policies
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The rule that pre-set the relation, the decision fields of the body and the decider's note.
 *
 * @spec openspec/specs/redaction-policy/spec.md#requirement-always-and-never-redact-term-lists-apply-on-every-detection-path-req-rpd-001-carried-from-filinq-entity-publication-policies
 */
final readonly class AlwaysMatchRelease {

	/**
	 * Constructor.
	 *
	 * @param string|null          $policyMatch The uuid of the rule that pre-set the relation, null when none did.
	 * @param array<string, mixed> $fields      The decision fields of the body (`decision`, `skipAnonymization`, ...).
	 * @param string|null          $note        The decider's note, trimmed; null when none.
	 */
	public function __construct(
		public ?string $policyMatch,
		public array $fields,
		public ?string $note = null,
	) {
	}//end __construct()
}//end class
