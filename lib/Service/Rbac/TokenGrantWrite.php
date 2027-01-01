<?php

/**
 * One issue or renewal of a personal token's grant, as the store writes it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeInterface;

/**
 * What {@see PersonalTokenGrantStore::write()} stores: the grant, who issues it, when, and the token's name.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class TokenGrantWrite {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $grant The validated grant.
	 * @param string               $actor Who issues or renews it.
	 * @param DateTimeInterface    $now   The moment of the act.
	 * @param string|null          $label The token's name as its owner knows it, or null to keep the stored one.
	 */
	public function __construct(
		public readonly array $grant,
		public readonly string $actor,
		public readonly DateTimeInterface $now,
		public readonly ?string $label = null,
	) {
	}//end __construct()
}//end class
