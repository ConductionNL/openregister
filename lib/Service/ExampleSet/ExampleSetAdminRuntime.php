<?php

/**
 * OpenRegister Example Set Admin Runtime
 *
 * The Nextcloud collaborators of ExampleSetAdminService, bundled so its
 * constructor stays short.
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

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

/**
 * App config, job list, set lock, crypto, clock and logger of the admin service.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetAdminRuntime {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig Holds one run record per set.
	 * @param IJobList        $jobs      Queues the run.
	 * @param ExampleSetLock  $lock      One run of a set at a time.
	 * @param ICrypto         $crypto    Seals the new passwords until they are read once.
	 * @param ITimeFactory    $time      Stamps the run.
	 * @param LoggerInterface $logger    Records a failed run.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly IAppConfig $appConfig,
		public readonly IJobList $jobs,
		public readonly ExampleSetLock $lock,
		public readonly ICrypto $crypto,
		public readonly ITimeFactory $time,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
