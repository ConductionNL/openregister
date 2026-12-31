<?php

/**
 * ConfidentialityProperties: the object properties a confidentiality rule reads.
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
 *
 * @spec openspec/specs/confidentiality-classification/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Confidentiality;

/**
 * The names of the three properties a confidentiality block points at.
 *
 * The tier property carries an object's tier, the ground property its legal
 * ground and the release property the moment it becomes public. A name is
 * null when the block does not give it, or when the rule fails closed.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 */
final class ConfidentialityProperties {

	/**
	 * Constructor.
	 *
	 * @param string|null $tier      The property carrying the tier, null when unknown.
	 * @param string|null $ground    The property carrying the legal ground.
	 * @param string|null $releaseAt The property carrying the release moment.
	 */
	public function __construct(
		public readonly ?string $tier,
		public readonly ?string $ground=null,
		public readonly ?string $releaseAt=null,
	) {
	}//end __construct()
}//end class
