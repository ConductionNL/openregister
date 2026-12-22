<?php

/**
 * ClaimReach: how far a claim of ownership carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * How far a claim of ownership carries: the record alone, or the record and its owned children.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
enum ClaimReach {
	case Record;
	case Family;

	/**
	 * Whether the claim carries to the record's children.
	 *
	 * @return bool True for a family claim.
	 */
	public function cascades(): bool {
		return $this === self::Family;
	}//end cascades()
}//end enum
