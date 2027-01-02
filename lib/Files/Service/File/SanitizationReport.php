<?php

/**
 * SanitizationReport
 *
 * Immutable per-category count record produced by an Office document
 * sanitiser. Persisted as JSON alongside the anonymisation result for audit.
 *
 * Per ADR-005 it carries ONLY counts and the applied sentinel string — never
 * document content, comment text, metadata values, or hyperlink URLs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use JsonSerializable;

/**
 * Immutable value object capturing the per-category sanitisation counts.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 *
 * @SuppressWarnings(PHPMD.LongVariable) The promoted properties are the report's JSON keys in the stored
 *                                       audit result and are passed by name; a shorter name changes that contract.
 */
final class SanitizationReport implements JsonSerializable {
	/**
	 * Distinct comments/annotations removed.
	 *
	 * @var int
	 */
	public private(set) int $commentsRemoved;

	/**
	 * Insert ranges accepted (unwrapped).
	 *
	 * @var int
	 */
	public private(set) int $trackedChangesAccepted;

	/**
	 * Delete ranges dropped.
	 *
	 * @var int
	 */
	public private(set) int $trackedChangesDropped;

	/**
	 * Revision (rsid) attributes removed.
	 *
	 * @var int
	 */
	public private(set) int $revisionAttributesStripped;

	/**
	 * Hyperlinks flattened to plain text.
	 *
	 * @var int
	 */
	public private(set) int $hyperlinksFlattened;

	/**
	 * Metadata fields replaced with sentinel.
	 *
	 * @var int
	 */
	public private(set) int $metadataFieldsScrubbed;

	/**
	 * Custom XML parts removed.
	 *
	 * @var int
	 */
	public private(set) int $customXmlPartsDropped;

	/**
	 * Person-identity field codes removed.
	 *
	 * @var int
	 */
	public private(set) int $fieldCodesStripped;

	/**
	 * The sentinel string used for scrubbing.
	 *
	 * @var string
	 */
	public readonly string $sentinelApplied;

	/**
	 * What a spreadsheet or presentation hid and the sanitiser took out; null
	 * for a document format, whose report keeps its own keys only.
	 *
	 * @var SanitizationHiddenCounts|null
	 */
	public readonly ?SanitizationHiddenCounts $hidden;

	/**
	 * The metadata fields removed because they could not be masked (name and
	 * reason, never the value); null for a run that did not mask metadata.
	 *
	 * @var list<array{field: string, reason: string}>|null
	 */
	public readonly ?array $unmaskableFields;

	/**
	 * Constructor.
	 *
	 * @param SanitizationRevisionCounts  $revisions       Comment and tracked-change counts.
	 * @param SanitizationStructureCounts $structure       Hyperlink, metadata, custom XML and field-code counts.
	 * @param string                      $sentinelApplied The sentinel string used for scrubbing.
	 * @param SanitizationHiddenCounts|null $hidden       Hidden sheets, rows, columns, slides and notes removed (spreadsheets and presentations only).
	 * @param list<array{field: string, reason: string}>|null $unmaskableFields Fields removed because they could not be masked (masked runs only).
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function __construct(
		SanitizationRevisionCounts $revisions = new SanitizationRevisionCounts(),
		SanitizationStructureCounts $structure = new SanitizationStructureCounts(),
		string $sentinelApplied = '',
		?SanitizationHiddenCounts $hidden = null,
		?array $unmaskableFields = null,
	) {
		$this->copyRevisionCounts(revisions: $revisions);
		$this->copyStructureCounts(structure: $structure);
		$this->sentinelApplied = $sentinelApplied;
		$this->hidden = $hidden;
		$this->unmaskableFields = $unmaskableFields;
	}//end __construct()

	/**
	 * Copy the revision counts onto their own properties.
	 *
	 * @param SanitizationRevisionCounts $revisions Comments and tracked changes removed.
	 *
	 * @return void
	 *
	 * @psalm-suppress InaccessibleProperty Called only from the constructor, where PHP lets the class initialise its readonly properties.
	 */
	private function copyRevisionCounts(SanitizationRevisionCounts $revisions): void {
		$this->commentsRemoved = $revisions->commentsRemoved;
		$this->trackedChangesAccepted = $revisions->trackedChangesAccepted;
		$this->trackedChangesDropped = $revisions->trackedChangesDropped;
		$this->revisionAttributesStripped = $revisions->revisionAttributesStripped;
	}//end copyRevisionCounts()

	/**
	 * Copy the structure counts onto their own properties.
	 *
	 * @param SanitizationStructureCounts $structure Hyperlinks, metadata, custom XML and field codes removed.
	 *
	 * @return void
	 *
	 * @psalm-suppress InaccessibleProperty Called only from the constructor, where PHP lets the class initialise its readonly properties.
	 */
	private function copyStructureCounts(SanitizationStructureCounts $structure): void {
		$this->hyperlinksFlattened = $structure->hyperlinksFlattened;
		$this->metadataFieldsScrubbed = $structure->metadataFieldsScrubbed;
		$this->customXmlPartsDropped = $structure->customXmlPartsDropped;
		$this->fieldCodesStripped = $structure->fieldCodesStripped;
	}//end copyStructureCounts()

	/**
	 * Serialise to a stable, ordered associative array.
	 *
	 * @return array<string, int|string|list<array{field: string, reason: string}>>
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'commentsRemoved' => $this->commentsRemoved,
			'trackedChangesAccepted' => $this->trackedChangesAccepted,
			'trackedChangesDropped' => $this->trackedChangesDropped,
			'revisionAttributesStripped' => $this->revisionAttributesStripped,
			'hyperlinksFlattened' => $this->hyperlinksFlattened,
			'metadataFieldsScrubbed' => $this->metadataFieldsScrubbed,
			'customXmlPartsDropped' => $this->customXmlPartsDropped,
			'fieldCodesStripped' => $this->fieldCodesStripped,
			'sentinelApplied' => $this->sentinelApplied,
		] + ($this->hidden?->toArray() ?? []) + $this->unmaskableBlock();
	}//end jsonSerialize()

	/**
	 * The `unmaskableFields` key of a masked run; nothing for a plain one.
	 *
	 * @return array<string, list<array{field: string, reason: string}>>
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	private function unmaskableBlock(): array {
		if ($this->unmaskableFields === null) {
			return [];
		}

		return ['unmaskableFields' => $this->unmaskableFields];
	}//end unmaskableBlock()
}//end class
