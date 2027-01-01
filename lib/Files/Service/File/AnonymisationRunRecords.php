<?php

/**
 * AnonymisationRunRecords
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * What one anonymisation run recorded besides its counts: the steps that ran,
 * the sanitisation report, the redaction profile and the irreversibility verdict.
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */
final class AnonymisationRunRecords {
	/**
	 * Hold the run's records.
	 *
	 * @param array<int, string>        $stepsRan     The content-altering steps that ran.
	 * @param SanitizationReport|null   $sanitization The last sanitisation report, if any.
	 * @param array<string, mixed>|null $profile      The redaction profile of the run, if any.
	 * @param array<string, mixed>|null $verification The run's irreversibility verdict, if any.
	 */
	public function __construct(
		public readonly array $stepsRan=[],
		public readonly ?SanitizationReport $sanitization=null,
		public readonly ?array $profile=null,
		public readonly ?array $verification=null,
	) {
	}//end __construct()
}//end class
