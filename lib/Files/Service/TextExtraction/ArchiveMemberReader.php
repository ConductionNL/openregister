<?php

/**
 * OpenRegister ArchiveMemberReader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * Reads the text of one archive member's bytes with the extractor its type
 * asks for: spreadsheet, plain text, PDF, word processor or e-mail.
 *
 * Split from {@see ArchiveTextExtractor}, which walks the archive; this class
 * only turns one member's bytes into text.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
 */
class ArchiveMemberReader {

	/**
	 * Office reader per member MIME type.
	 *
	 * @var array<string, string>
	 */
	private const WORD_READERS = [
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'Word2007',
		'application/vnd.oasis.opendocument.text'                                 => 'ODText',
	];

	/**
	 * Spreadsheet member MIME types.
	 *
	 * @var array<int, string>
	 */
	private const SPREADSHEET_TYPES = [
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'application/vnd.ms-excel',
		'application/vnd.oasis.opendocument.spreadsheet',
		'text/csv',
	];

	/**
	 * Constructor.
	 *
	 * @param PdfExtractor         $pdf         PDF text.
	 * @param SpreadsheetExtractor $spreadsheet Spreadsheet text.
	 * @param EmlParser            $eml         E-mail text.
	 */
	public function __construct(
		private readonly PdfExtractor $pdf,
		private readonly SpreadsheetExtractor $spreadsheet,
		private readonly EmlParser $eml,
	) {
	}//end __construct()

	/**
	 * The text of a member's bytes, read the way its type asks.
	 *
	 * @param string $bytes    The member bytes.
	 * @param string $mimeType Its detected MIME type.
	 *
	 * @return string|null The text, or null for a type without an extractor.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	public function memberText(string $bytes, string $mimeType): ?string {
		if (in_array($mimeType, self::SPREADSHEET_TYPES, true) === true) {
			return $this->spreadsheet->readBytes(content: $bytes);
		}

		if (str_starts_with($mimeType, 'text/') === true || in_array($mimeType, ['application/json', 'application/xml'], true) === true) {
			return $bytes;
		}

		return $this->documentText(bytes: $bytes, mimeType: $mimeType);
	}//end memberText()

	/**
	 * The text of a document member (PDF, word processor, e-mail).
	 *
	 * @param string $bytes    The member bytes.
	 * @param string $mimeType Its detected MIME type.
	 *
	 * @return string|null The text, or null for a type without an extractor.
	 */
	private function documentText(string $bytes, string $mimeType): ?string {
		if ($mimeType === 'application/pdf') {
			return $this->pdf->extractText(pdfBytes: $bytes);
		}

		if (isset(self::WORD_READERS[$mimeType]) === true) {
			return (new WordTextReader())->read(bytes: $bytes, format: self::WORD_READERS[$mimeType]);
		}

		if ($mimeType === 'message/rfc822') {
			return $this->eml->flatten(structure: $this->eml->parseBytes(bytes: $bytes));
		}

		return null;
	}//end documentText()
}//end class
