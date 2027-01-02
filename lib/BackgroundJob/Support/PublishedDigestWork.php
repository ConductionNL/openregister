<?php

/**
 * OpenRegister published digest work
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

use OCA\OpenRegister\Service\File\PublishedDigestRecords;
use OCA\OpenRegister\Service\File\PublishedDigestInterface;

/**
 * What the published-digest verification works with: the open digest records
 * and the service that verifies a file and records a mismatch.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */
final class PublishedDigestWork {
	/**
	 * Bundle the services.
	 *
	 * @param PublishedDigestRecords   $records The open records and the file and object each one names.
	 * @param PublishedDigestInterface $service Verifies a file and records a mismatch.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function __construct(
		public readonly PublishedDigestRecords $records,
		public readonly PublishedDigestInterface $service,
	) {
	}//end __construct()
}//end class
