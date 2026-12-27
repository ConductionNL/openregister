<?php

/**
 * OpenRegister Example Set Admin Parts
 *
 * The required stores and the optional helpers of the admin service in one value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;



/**
 * The required stores and the optional helpers of the admin service in one value.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetAdminParts {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetAdminStores $stores The catalogue, record, installer and remover.
	 * @param ExampleSetAdminExtras $extras The optional daily marks, hardening, sign-up and seed hooks.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ExampleSetAdminStores $stores,
		public readonly ExampleSetAdminExtras $extras,
	) {
	}//end __construct()
}//end class
