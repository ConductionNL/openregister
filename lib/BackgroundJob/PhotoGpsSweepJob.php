<?php

/**
 * Queued job that strips GPS from every cached EXIF row.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Photos\PhotoGpsSweep;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Queued when an administrator turns photo GPS stripping on, so a row nobody reads again loses its coordinates too.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */
class PhotoGpsSweepJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory  $time  Time factory.
	 * @param PhotoGpsSweep $sweep The sweep over the cache rows.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly PhotoGpsSweep $sweep,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Run the sweep.
	 *
	 * @param mixed $argument Job arguments (unused).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $argument is required by the OCP QueuedJob contract.
	 */
	#[\Override]
	protected function run($argument): void {
		$this->sweep->run();
	}//end run()
}//end class
