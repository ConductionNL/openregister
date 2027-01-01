<?php

/**
 * AnonymisationRunRecord
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * What one anonymisation run puts on its log row.
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */
final class AnonymisationRunRecord {
	/**
	 * Hold the run's outcome.
	 *
	 * @param int                       $fileId       The source file id (0 when absent) that keys the row.
	 * @param string                    $mimeType     The source MIME type, '' when unknown.
	 * @param int                       $replacements The number of substitutions applied, or of regions burned.
	 * @param array<int, string>        $stepsRan     The content-altering steps that ran.
	 * @param SanitizationReport|null   $sanitization The last sanitisation report, if any.
	 * @param array<string, mixed>|null $profile      The redaction profile of the run, if any.
	 * @param array<string, mixed>|null $verification The run's irreversibility verdict, if any.
	 */
	public function __construct(
		public readonly int $fileId,
		public readonly string $mimeType,
		public readonly int $replacements,
		public readonly array $stepsRan=[],
		public readonly ?SanitizationReport $sanitization=null,
		public readonly ?array $profile=null,
		public readonly ?array $verification=null,
	) {
	}//end __construct()
}//end class
