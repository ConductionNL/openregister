<?php

/**
 * OpenRegister registers exchange services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

/**
 * How a register leaves and enters OpenRegister: its configuration bundle, its
 * GitHub publication and OpenAPI document, and the export and import of its objects.
 *
 * @spec openspec/specs/register-service-extensions/spec.md
 */
final class RegisterExchange {
	/**
	 * Bundle the services.
	 *
	 * @param RegisterIntegrations $integrations Configuration, GitHub, OpenAPI and container.
	 * @param LazyObjectTransfer   $transfer     Export and import, built on first use.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function __construct(
		public readonly RegisterIntegrations $integrations,
		public readonly LazyObjectTransfer $transfer,
	) {
	}//end __construct()
}//end class
