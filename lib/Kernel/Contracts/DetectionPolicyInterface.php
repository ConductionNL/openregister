<?php

/**
 * DetectionPolicyInterface: the redaction term lists applied to a method's detections.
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
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Applies the always and never-redact term lists to what a detection method found.
 *
 * Detection (Files) asks this after every method; the term lists belong to
 * Configuration, which binds its DetectionPolicy to this contract (ADR-013).
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
interface DetectionPolicyInterface {

	/**
	 * Add the always terms the method missed and attach the matching rule to every detection.
	 *
	 * A matched detection carries `policyMatch`: `rule` (the winning rule's
	 * uuid), `decision` (`redact` or `release`), `bases` (the rule's grounds)
	 * and `matched` (the uuids of every matching rule).
	 *
	 * @param array<int, array<string, mixed>> $detected   The method's detections (type, value, position_start, position_end, confidence).
	 * @param string                           $text       The text that was scanned.
	 * @param string|null                      $requestRef The request of the call (`policyContext.requestRef`), null for none.
	 * @param array<string, mixed>             $policyContext The call's `policyContext`; its profile's grounds fill a detection no rule or pattern grounded.
	 *
	 * @return array<int, array<string, mixed>> The detections, the added ones last.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function apply(array $detected, string $text, ?string $requestRef=null, array $policyContext=[]): array;
}//end interface
