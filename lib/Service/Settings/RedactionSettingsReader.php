<?php

/**
 * OpenRegister Redaction Settings Reader
 *
 * Reads the redaction and person-detection settings out of the stored file settings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;

/**
 * The redaction port and the person-detection sources, read from the `fileManagement` blob.
 *
 * The person-detection sources come from PersonDetectionSourcesReader; this class
 * adds the redaction settings the port declares on top of them.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */
final class RedactionSettingsReader extends PersonDetectionSourcesReader implements RedactionSettingsInterface
{

	/**
	 * The minimum confidence a detection needs, from the organisation's file settings.
	 *
	 * Read at request time by every detection path, so a changed setting applies
	 * to the next detection without a restart.
	 *
	 * @return float A number between 0 and 1; the default when none is stored.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-the-confidence-threshold-is-an-organisation-setting-req-adi-007
	 */
	#[\Override]
	public function confidenceThreshold(): float {
		return $this->anonymisationForm()->confidenceThreshold();
	}//end confidenceThreshold()

	/**
	 * Whether anonymised output waits for a person's check of every detection.
	 *
	 * Off unless an administrator switched it on: only `true` turns it on.
	 *
	 * @return bool True when review is required.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md
	 */
	#[\Override]
	public function requireReview(): bool {
		return (($this->anonymisationForm()->storedAnonymisation()[FileSettingsHandler::REQUIRE_REVIEW_KEY] ?? false) === true);
	}//end requireReview()

	/**
	 * Whether the person who checked a document may not also anonymise it.
	 * Off unless an administrator switched it on: only `true` turns it on.
	 *
	 * @return bool True when a colleague must anonymise what someone checked.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md
	 */
	#[\Override]
	public function fourEyes(): bool {
		return (($this->anonymisationForm()->storedAnonymisation()[FileSettingsHandler::FOUR_EYES_KEY] ?? false) === true);
	}//end fourEyes()

	/**
	 * How long an unredacted original is kept after its redacted copy is
	 * published: `keep` (the default, nothing is deleted) or an ISO 8601
	 * duration such as `P90D`.
	 *
	 * @return string The retention.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	#[\Override]
	public function originalRetention(): string {
		return AnonymisationSettingsNormaliser::normaliseRetention(
			value: ($this->anonymisationForm()->storedAnonymisation()[FileSettingsHandler::ORIGINAL_RETENTION_KEY] ?? null)
		);
	}//end originalRetention()

	/**
	 * The mask form per entity type, from the organisation's file settings.
	 *
	 * Read at anonymisation time, so a saved form applies to the next document.
	 * A stored value that no longer validates masks nothing: the placeholder is
	 * the form that reveals least.
	 *
	 * @return array<string, array{form: string, n?: int}> Entity type to form; empty when none is set.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-a-detection-may-be-masked-in-part-with-the-form-set-per-entity-type-req-pis-010
	 */
	#[\Override]
	public function maskForms(): array {
		return $this->anonymisationForm()->maskForms();
	}//end maskForms()

}//end class
