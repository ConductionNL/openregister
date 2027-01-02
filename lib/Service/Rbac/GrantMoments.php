<?php

/**
 * OpenRegister grant moments
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTime;

/**
 * The two moments of a grant: when it ends and when it was shared.
 *
 * A plain value with no OpenRegister dependencies, like {@see GrantTerms} it is carried in.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-grants-on-its-objects
 */
final readonly class GrantMoments {
	/**
	 * Constructor.
	 *
	 * @param DateTime|null $expiresAt When the grant ends; null for no end.
	 * @param DateTime|null $sharedAt  The share time to record; null for now.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-grants-on-its-objects
	 */
	public function __construct(
		public ?DateTime $expiresAt = null,
		public ?DateTime $sharedAt = null,
	) {
	}//end __construct()
}//end class
