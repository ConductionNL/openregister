<?php

/**
 * The optional services of occ openregister:example-set:install: the daily-refresh marks and the web runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDailyMarksInterface;

/**
 * The optional services of occ openregister:example-set:install: the daily-refresh marks and the web runs.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
 */
final class ExampleSetInstallExtras {
	/**
	 * Bundle the services.
	 *
	 * @param ExampleSetDailyMarksInterface|null   $daily Marks a set for the daily refresh.
	 * @param ExampleSetAdminServiceInterface|null $admin Runs started over HTTP; a set with one queued or running is refused.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	public function __construct(
		public readonly ?ExampleSetDailyMarksInterface $daily=null,
		public readonly ?ExampleSetAdminServiceInterface $admin=null,
	) {
	}//end __construct()
}//end class
