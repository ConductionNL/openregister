<?php

/**
 * The subject's values an erasure takes out, and who carries the erasure out
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

/**
 * The subject's identifier and matched values, and the acting user the act entry names.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
final class ErasedValues {
	/**
	 * Constructor.
	 *
	 * @param array<int, string> $values  The subject's identifier and matched values.
	 * @param string             $actorId Who carries out the erasure.
	 */
	public function __construct(
		public readonly array $values,
		public readonly string $actorId,
	) {
	}//end __construct()

	/**
	 * The values trimmed, lower-cased and once each, without empty ones.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
	 */
	public function needles(): array {
		return array_values(array_unique(array_filter(array_map(static fn (string $v): string => strtolower(trim($v)), $this->values))));
	}//end needles()
}//end class
