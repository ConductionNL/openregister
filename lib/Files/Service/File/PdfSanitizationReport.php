<?php

/**
 * PdfSanitizationReport
 *
 * What a PDF sanitisation removed, as counts, and which PDF/A-3 archival
 * attachments it kept, by name and relationship. Never removed content.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use JsonSerializable;

/**
 * Counts of one PDF sanitisation.
 *
 * @SuppressWarnings(PHPMD.LongVariable) The properties are the report's JSON keys in the stored
 *                                       audit result and are read by name; a shorter name changes that contract.
 *
 * @psalm-type MetadataPass = array{info_fields_stripped?: int, xmp_stripped?: bool}
 * @psalm-type PayloadPass = array{
 *     annotationsRemoved?: int,
 *     embeddedFilesRemoved?: int,
 *     javascriptRemoved?: int,
 *     openActionsRemoved?: int,
 *     additionalActionsRemoved?: int,
 *     preservedAttachments?: list<array{name: string, relationship: string}>
 * }
 */
final class PdfSanitizationReport implements JsonSerializable {

	/**
	 * /Info identity fields replaced.
	 *
	 * @var integer
	 */
	public readonly int $metadataFieldsScrubbed;

	/**
	 * Whether XMP identity namespaces were stripped.
	 *
	 * @var boolean
	 */
	public readonly bool $xmpScrubbed;

	/**
	 * Annotations removed (form field widgets stay).
	 *
	 * @var integer
	 */
	public readonly int $annotationsRemoved;

	/**
	 * Embedded files removed.
	 *
	 * @var integer
	 */
	public readonly int $embeddedFilesRemoved;

	/**
	 * JavaScript entries and actions removed.
	 *
	 * @var integer
	 */
	public readonly int $javascriptRemoved;

	/**
	 * /OpenAction entries removed.
	 *
	 * @var integer
	 */
	public readonly int $openActionsRemoved;

	/**
	 * /AA entries removed.
	 *
	 * @var integer
	 */
	public readonly int $additionalActionsRemoved;

	/**
	 * PDF/A-3 archival attachments kept.
	 *
	 * @var list<array{name: string, relationship: string}>
	 */
	public readonly array $preservedAttachments;

	/**
	 * Constructor: the report of the two sanitising passes, each as that pass returns it.
	 *
	 * A count a pass does not report is zero, a flag false and the kept attachments empty, so
	 * `new PdfSanitizationReport()` is the report of a PDF nothing was removed from.
	 *
	 * @param MetadataPass $metadata What {@see Pdf\PdfMetadataSanitizer::sanitize()} scrubbed.
	 * @param PayloadPass  $payload  What {@see Pdf\PdfPayloadStripper::strip()} removed and kept.
	 */
	public function __construct(array $metadata=[], array $payload=[]) {
		$this->metadataFieldsScrubbed   = (int) ($metadata['info_fields_stripped'] ?? 0);
		$this->xmpScrubbed              = (bool) ($metadata['xmp_stripped'] ?? false);
		$this->annotationsRemoved       = ($payload['annotationsRemoved'] ?? 0);
		$this->embeddedFilesRemoved     = ($payload['embeddedFilesRemoved'] ?? 0);
		$this->javascriptRemoved        = ($payload['javascriptRemoved'] ?? 0);
		$this->openActionsRemoved       = ($payload['openActionsRemoved'] ?? 0);
		$this->additionalActionsRemoved = ($payload['additionalActionsRemoved'] ?? 0);
		$this->preservedAttachments     = ($payload['preservedAttachments'] ?? []);
	}//end __construct()

	/**
	 * The report as plain data.
	 *
	 * @return array<string, mixed> The counts and the preserved attachments.
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'metadataFieldsScrubbed' => $this->metadataFieldsScrubbed,
			'xmpScrubbed' => $this->xmpScrubbed,
			'annotationsRemoved' => $this->annotationsRemoved,
			'embeddedFilesRemoved' => $this->embeddedFilesRemoved,
			'javascriptRemoved' => $this->javascriptRemoved,
			'openActionsRemoved' => $this->openActionsRemoved,
			'additionalActionsRemoved' => $this->additionalActionsRemoved,
			'preservedAttachments' => $this->preservedAttachments,
		];

	}//end jsonSerialize()
}//end class
