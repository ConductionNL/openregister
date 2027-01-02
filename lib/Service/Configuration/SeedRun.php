<?php

/**
 * SeedRun: which seed directory one run read, its digest and when it ran.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

/**
 * The directory, digest and moment of one seed run, the part of a
 * {@see SeedReport} that says which run it reports on.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SeedRun {

	/**
	 * Describe a run.
	 *
	 * @param string $directory The seed directory as configured.
	 * @param string $digest    The SHA-256 over the directory's file names and contents ('' when it could not be read).
	 * @param string $moment    When the run happened, ISO 8601.
	 */
	public function __construct(
		public readonly string $directory,
		public readonly string $digest,
		public readonly string $moment,
	) {
	}//end __construct()
}//end class
