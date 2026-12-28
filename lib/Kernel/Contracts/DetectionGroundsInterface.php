<?php

/**
 * DetectionGroundsInterface: the contract that grounds detections from the call's chosen profile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contracts
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Writes the chosen profile's ground per entity type into the detections no rule or pattern grounded.
 *
 * Detection (Files) asks this after the term lists have run; the profiles
 * belong to Configuration, which binds its ProfileGrounds to this contract (ADR-013).
 *
 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
 */
interface DetectionGroundsInterface {

	/**
	 * The detections, `bases` set where the chosen profile grounds an ungrounded one.
	 *
	 * @param array<int, array<string, mixed>> $detected      The detections with their matches.
	 * @param array<string, mixed>             $policyContext The call's `policyContext`, which names or binds the profile.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
	 */
	public function fill(array $detected, array $policyContext): array;
}//end interface
