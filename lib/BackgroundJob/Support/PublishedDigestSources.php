<?php

/**
 * OpenRegister published digest sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

/**
 * What the published-digest verification reads: the recorded digests and the files and objects they
 * cover.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class PublishedDigestSources {
	/**
	 * Bundle the services.
	 *
	 * @param PublishedDigestRecords $records The digests and the verifying service.
	 * @param PublishedDigestTargets $targets The file root and the object finder.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly PublishedDigestRecords $records,
		public readonly PublishedDigestTargets $targets,
	) {
	}//end __construct()
}//end class
