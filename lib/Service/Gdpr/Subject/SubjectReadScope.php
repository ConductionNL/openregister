<?php

/**
 * OpenRegister Subject Read Scope
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Subject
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

namespace OCA\OpenRegister\Service\Gdpr\Subject;

/**
 * Which scoping a subject search applies: RBAC and tenant scoping.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Subject
 */
final class SubjectReadScope {

	/**
	 * Constructor.
	 *
	 * @param bool $rbac         Apply RBAC scoping.
	 * @param bool $multitenancy Apply tenant scoping.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly bool $rbac,
		public readonly bool $multitenancy,
	) {

	}//end __construct()
}//end class
