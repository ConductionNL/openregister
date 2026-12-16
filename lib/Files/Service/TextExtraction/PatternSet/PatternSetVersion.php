<?php

/**
 * OpenRegister PatternSetVersion
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction\PatternSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction\PatternSet;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Kernel\Contracts\BasePatternSetInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\DetectionPatternsVersionInterface;

/**
 * Says which version of the pattern set the built-in detection backend uses.
 *
 * The backend recognises with {@see NlPatternSet}, so its version and change
 * day are the ones reported.
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
 */
final class PatternSetVersion implements DetectionPatternsVersionInterface, BasePatternSetInterface {

	/**
	 * The version of the pattern set.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 */
	#[\Override]
	public function patternsVersion(): string {
		return NlPatternSet::VERSION;
	}//end patternsVersion()

	/**
	 * The day the pattern set last changed.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-the-detector-says-when-it-last-changed-req-adi-004
	 */
	#[\Override]
	public function patternsChangedAt(): string {
		return NlPatternSet::CHANGED_AT;
	}//end patternsChangedAt()

	/**
	 * The shipped pattern set as the redaction policy's base layer.
	 *
	 * @return array{name: string, version: string, changedAt: string, entityTypes: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
	 */
	#[\Override]
	public function basePatternSet(): array {
		return [
			'name'        => 'NlPatternSet',
			'version'     => $this->patternsVersion(),
			'changedAt'   => $this->patternsChangedAt(),
			'entityTypes' => [
				EntityRecognitionHandler::ENTITY_TYPE_SSN,
				EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE,
			],
		];
	}//end basePatternSet()
}//end class
