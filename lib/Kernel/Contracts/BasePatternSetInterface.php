<?php

/**
 * BasePatternSetInterface: the shipped pattern set, as the base layer of the detection policy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * What the shipped pattern set is, so the redaction policy reports it as its
 * base layer without naming the Files area's pattern classes (ADR-013 Rule 1).
 * Implemented by Files\Service\TextExtraction\PatternSet\PatternSetVersion.
 */
interface BasePatternSetInterface {

	/**
	 * The shipped pattern set: its name, version, change day and the entity
	 * types it reports.
	 *
	 * @return array{name: string, version: string, changedAt: string, entityTypes: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
	 */
	public function basePatternSet(): array;
}//end interface
