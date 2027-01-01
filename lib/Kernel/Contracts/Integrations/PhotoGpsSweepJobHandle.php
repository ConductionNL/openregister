<?php
/**
 * PhotoGpsSweepJobHandle: the job-list name of the photo GPS sweep.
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
 * The class string the configuration settings hand to IJobList::add() to sweep GPS from stored photos.
 *
 * A constant holder, never bound or resolved. The name is a string, not `PhotoGpsSweepJob::class`, so
 * the settings code does not depend on the Integrations job; PhotoGpsSweepJobHandleTest pins that the
 * string is the job class.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */
interface PhotoGpsSweepJobHandle {

	/**
	 * The photo GPS sweep job.
	 */
	public const PHOTO_GPS_SWEEP = 'OCA\\OpenRegister\\BackgroundJob\\PhotoGpsSweepJob';
}//end interface
