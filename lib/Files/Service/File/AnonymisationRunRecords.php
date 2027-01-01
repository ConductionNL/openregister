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
	 * The content-altering steps that ran.
	 *
	 * @var array<int, string>
	 */
	public readonly array $stepsRan;

	/**
	 * The last sanitisation report, if any.
	 *
	 * @var SanitizationReport|null
	 */
	public readonly ?SanitizationReport $sanitization;

	/**
	 * The redaction profile of the run, if any.
	 *
	 * @var array<string, mixed>|null
	 */
	public readonly ?array $profile;

	/**
	 * The run's irreversibility verdict, if any.
	 *
	 * @var array<string, mixed>|null
	 */
	public readonly ?array $verification;

	/**
	 * Hold the run's records; a record left out is empty.
	 *
	 * @param array<string, mixed> $records The run's records: stepsRan (list of step names), sanitization
	 *                                      (SanitizationReport|null), profile and verification (arrays or null).
	 */
	public function __construct(array $records=[]) {
		$this->stepsRan     = ($records['stepsRan'] ?? []);
		$this->sanitization = ($records['sanitization'] ?? null);
		$this->profile      = ($records['profile'] ?? null);
		$this->verification = ($records['verification'] ?? null);
	}//end __construct()
}//end class
