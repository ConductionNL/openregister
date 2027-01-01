<?php

/**
 * ConfidentialityReader: who asks to read a classified object, and when.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Confidentiality;

use DateTimeInterface;

/**
 * The caller's groups and the moment of the read, as ConfidentialityRule::admits weighs them.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 */
final class ConfidentialityReader {
	/**
	 * Constructor.
	 *
	 * @param array<int, string> $groups The caller's groups.
	 * @param DateTimeInterface  $now    The moment of the read, against which a release moment is weighed.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
	 */
	public function __construct(
		public readonly array $groups,
		public readonly DateTimeInterface $now,
	) {
	}//end __construct()

	/**
	 * Whether the caller holds this group.
	 *
	 * @param string $group The group a tier requires.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
	 */
	public function holds(string $group): bool {
		return in_array($group, $this->groups, true);
	}//end holds()
}//end class
