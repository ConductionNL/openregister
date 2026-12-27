<?php

/**
 * OpenRegister Example Set Admin Extras
 *
 * The optional collaborators of ExampleSetAdminService, bundled so its
 * constructor stays short. Each one that is absent is skipped.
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
 * The daily marks, hardening, sign-up routing and seed hooks of the admin service; each may be absent.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetAdminExtras {
	/**
	 * Constructor.
	 *
	 * @param ?ExampleSetDailyMarksInterface       $daily     Marks a set for the daily refresh when a run asks for it.
	 * @param ?ExampleSetHardening                 $hardening Records the platform administrators and keeps group admin to them.
	 * @param ?ExampleSetRegistration              $signUp    Routes self-registered accounts to the group the set names.
	 * @param ?ExampleSetSeedHooks                 $seeds     Applies and reverts the apps' seed hooks the fragments name.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?ExampleSetDailyMarksInterface $daily=null,
		public readonly ?ExampleSetHardening $hardening=null,
		public readonly ?ExampleSetRegistration $signUp=null,
		public readonly ?ExampleSetSeedHooks $seeds=null,
	) {
	}//end __construct()
}//end class
