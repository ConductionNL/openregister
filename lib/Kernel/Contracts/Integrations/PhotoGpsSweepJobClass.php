<?php

/**
 * PhotoGpsSweepJobClass: the class name of the photo GPS sweep job, for whoever queues it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The class name of the background job that strips GPS from every cached photo row, for the settings handler,
 * which only queues it.
 *
 * Fully qualified, without an import, so the settings handler names no Integrations class;
 * a unit test pins it equal to the job class.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */
final class PhotoGpsSweepJobClass {

	/**
	 * The job that strips GPS from every cached photo row.
	 *
	 * @var string The job's class name (see the class docblock).
	 */
	public const NAME = \OCA\OpenRegister\BackgroundJob\PhotoGpsSweepJob::class;

	/**
	 * Not instantiated: a holder of constants.
	 */
	private function __construct() {
	}//end __construct()
}//end class
