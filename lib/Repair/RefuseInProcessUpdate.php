<?php

/**
 * Repair step that stops an app update running inside the process of the previous release.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\AppInfo\Application;
use OCA\OpenRegister\AppInfo\RegisteredRelease;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Stops the update before any migration when the new release would run on the old release's registrations (#11363).
 *
 * `occ app:update` and the Update button on the Apps page replace the files and
 * call upgradeApp() in the process that already ran the previous release's
 * Application::register(). The new migrations and repair steps are then built
 * from the old service registrations and old, already loaded classes: measured
 * on Nextcloud 34 + PostgreSQL 16 from 2.1.47-beta.2, three steps cannot be built
 * and the update dies on a TypeError in LogDanglingLinkedTypes, halfway. No step
 * can repair that from inside the process, so this one, the first pre-migration
 * step, stops the update before anything changes and says how to finish it:
 * `occ upgrade` runs the same update in a fresh process.
 *
 * It throws an Error because Nextcloud's Repair::run() logs an Exception and
 * carries on with the next step and the migrations.
 *
 * Its only dependency is a core service, so it builds on any release's registrations.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
 */
class RefuseInProcessUpdate implements IRepairStep {

	/**
	 * Constructor
	 *
	 * @param IAppManager $appManager Reads the version now on disk.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
	 */
	public function getName(): string {
		return 'Check that OpenRegister updates in a process that registered this release';
	}//end getName()

	/**
	 * Stop the update when this process registered another release.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @throws InProcessUpdateRefused When the registered release is not the one on disk.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
	 */
	public function run(IOutput $output): void {
		if ($this->applicationIsLoaded() === false) {
			// Nothing registered yet, so nothing stale: the container builds every step from the files on disk.
			return;
		}

		$onDisk     = $this->appManager->getAppVersion(Application::APP_ID, false);
		$registered = RegisteredRelease::version();
		if ($registered === $onDisk) {
			return;
		}

		$message = 'OpenRegister '.$onDisk.' cannot finish its update in this process: it still runs the registrations of '
			.($registered ?? 'the previous release').'. The new files are in place and nothing has been migrated yet. '
			.'Run `occ upgrade` to finish the update, or update through VersionIQ 1.6.7 or newer.';
		$output->warning($message);

		throw new InProcessUpdateRefused($message);
	}//end run()

	/**
	 * Whether this process has loaded the Application class, i.e. some release registered the app.
	 *
	 * @return bool True when loaded.
	 */
	protected function applicationIsLoaded(): bool {
		return class_exists(Application::class, false);
	}//end applicationIsLoaded()
}//end class
