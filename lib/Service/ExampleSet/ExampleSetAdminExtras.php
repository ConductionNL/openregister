<?php

/**
 * OpenRegister Example Set Admin Extras
 *
 * The optional helpers of the admin service (daily marks, hardening, sign-up, seed hooks), bundled so its constructor stays short.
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
 * The optional helpers of the admin service (daily marks, hardening, sign-up, seed hooks), bundled so its constructor stays short.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetAdminExtras {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetDailyMarksInterface|null $daily     Marks a set for the daily refresh when a run asks for it.
	 * @param ExampleSetHardening|null           $hardening Records the platform administrators and keeps group admin to them.
	 * @param ExampleSetRegistration|null        $signUp    Routes self-registered accounts to the group the set names.
	 * @param ExampleSetSeedHooks|null           $seeds     Applies and reverts the apps' seed hooks the fragments name.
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
