<?php

/**
 * EntityRecognitionRules
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets;
use OCA\OpenRegister\Kernel\Contracts\DetectionGroundsInterface;
use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;

/**
 * What decides a detection of the entity recognition handler: the organisation's settings,
 * the jurisdiction patterns, the redaction policy and the person registers.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */
final class EntityRecognitionRules {
	/**
	 * Bundle the rules.
	 *
	 * @param RedactionSettingsInterface|null $fileSettings The organisation's detection threshold (REQ-ADI-007).
	 * @param JurisdictionPatternSets         $patternSets  The jurisdiction pattern sets and their merge.
	 * @param DetectionPolicyInterface|null   $policy       The always and never-redact lists applied after every method (REQ-RPD-001).
	 * @param EntityRecognitionPeople         $people       The officials and the person and place registers.
	 * @param DetectionGroundsInterface|null   $grounds      The chosen profile's grounds for detections no rule or pattern grounded (REQ-RPD-005).
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	public function __construct(
		public readonly ?RedactionSettingsInterface $fileSettings=null,
		public readonly JurisdictionPatternSets $patternSets=new JurisdictionPatternSets(),
		public readonly ?DetectionPolicyInterface $policy=null,
		public readonly EntityRecognitionPeople $people=new EntityRecognitionPeople(),
		public readonly ?DetectionGroundsInterface $grounds=null,
	) {
	}//end __construct()
}//end class
