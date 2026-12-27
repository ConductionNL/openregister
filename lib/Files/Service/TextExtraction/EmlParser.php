<?php

/**
 * EML (`message/rfc822`) parser.
 *
 * Two paths share an underlying `zbateson/mail-mime-parser` invocation:
 *
 *   - `parse(File $file): EmlStructure` — the structured-parse path
 *     used by `TextExtractionService::parseEmlStructured()` and (via
 *     DI lookup) by DocuDesk's `eml-pdf-assembly` for rich PDF/A-3
 *     rendering. MUST throw `EmlParseException` on irrecoverable
 *     malformed input; consumers rely on exception propagation for
 *     their fallback paths.
 *
 *   - `flatten(EmlStructure $structure, int $depth = 0): string` —
 *     the flat plain-text path used by `extractEml` for the entity
 *     detection / text extraction pipeline. Format: header block
 *     (From / To / Cc / Subject / Date), blank line, body
 *     (`text/plain` if present, otherwise HTML stripped to text),
 *     attachments listed under marker lines. Nested EML attachments
 *     are inlined via recursive `flatten()`.
 *
 * **v1 scope note (per the change's design doc):** non-EML extractable
 * attachments (PDF, DOCX, text, …) are listed by name + MIME type
 * only; inline-text extraction for those types requires a
 * `TextExtractionService::extractFromBytes` primitive that does not
 * yet exist. Tracked as a follow-up. The DocuDesk-side
 * `eml-pdf-assembly` consumer handles rich attachment rendering
 * separately and does not depend on flat-path inlining.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-non-utf-8-body-parts-must-be-transcoded-to-utf-8-on-a-best-effort-basis
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Exception\EmlParseException;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * Parser for `message/rfc822` files.
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 */
class EmlParser {
	/**
	 * Maximum recursion depth for nested `message/rfc822` attachments.
	 *
	 * Root parse is depth 0; the limit of 3 permits parses at depths
	 * 0, 1, 2, 3. Any deeper `message/rfc822` attachment is exposed
	 * via its `EmlAttachment` shell with `nestedEml = null`.
	 *
	 * @var int
	 */
	public const MAX_DEPTH = 3;

	/**
	 * Encodings tried when a body part is not UTF-8.
	 *
	 * @var array<int, string>
	 */
	private const ENCODING_CANDIDATES = ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ISO-8859-15'];

	/**
	 * Underlying mime parser, lazily constructed.
	 *
	 * @var MailMimeParser|null
	 */
	private ?MailMimeParser $parser = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Structured log sink (PII-sanitised — see
	 *                                `sanitisePiiForLogging`).
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Parse an EML file into a structured `EmlStructure`.
	 *
	 * @param File $file The Nextcloud File node to parse.
	 * @param int $depth Current recursion depth (root = 0).
	 *
	 * @return EmlStructure The parsed structure.
	 *
	 * @throws EmlParseException When the input is irrecoverably malformed.
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public function parse(File $file, int $depth = 0): EmlStructure {
		try {
			$stream  = self::openStream(file: $file);
			$message = $this->getParser()->parse(resource: $stream, attached: true);
		} catch (EmlParseException $emlError) {
			throw $emlError;
		} catch (Throwable $error) {
			// Sanitise — the underlying parser may embed header fragments
			// in its message; we never log raw bytes.
			throw new EmlParseException(
				message: 'EML parse failure (' . get_class($error) . ')'
			);
		}//end try

		return $this->parseMessage(message: $message, depth: $depth);
	}//end parse()

	/**
	 * Open an EML file for reading.
	 *
	 * @param File $file The EML file.
	 *
	 * @return resource The stream.
	 *
	 * @throws EmlParseException When the file cannot be opened.
	 */
	private static function openStream(File $file) {
		$stream = $file->fopen(mode: 'r');
		if ($stream === false) {
			throw new EmlParseException(message: 'Failed to open EML file stream');
		}

		return $stream;
	}//end openStream()

	/**
	 * Parse the bytes of a message that does not come from a Nextcloud file,
	 * such as a member of an archive.
	 *
	 * @param string $bytes The message bytes.
	 *
	 * @return EmlStructure
	 *
	 * @throws EmlParseException On a parse failure; the message names the cause class only.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	public function parseBytes(string $bytes): EmlStructure {
		try {
			$message = $this->getParser()->parse($bytes, true);
		} catch (Throwable $error) {
			throw new EmlParseException(message: 'EML parse failure (' . get_class($error) . ')');
		}

		return $this->parseMessage(message: $message);
	}//end parseBytes()

	/**
	 * Parse an in-memory IMessage into `EmlStructure`.
	 *
	 * Used internally for recursive nested-EML extraction; also reusable
	 * by tests that construct a message in memory.
	 *
	 * @param IMessage $message The parsed message.
	 * @param int $depth Current recursion depth.
	 *
	 * @return EmlStructure
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public function parseMessage(IMessage $message, int $depth = 0): EmlStructure {
		$headers = (new EmlHeaderReader())->read(message: $message);
		$body = $this->extractBody(message: $message);
		$attachments = (new EmlAttachmentReader(
			nestedParse: fn (string $bytes, int $level): ?EmlStructure => $this->nestedEmlAt(bytes: $bytes, depth: $level)
		))->read(message: $message, depth: $depth);

		return new EmlStructure(
			headers: $headers,
			body: $body,
			attachments: $attachments
		);
	}//end parseMessage()

	/**
	 * Build the flat plain-text representation of an EmlStructure.
	 *
	 * Order: header block, blank line, body (plainText preferred),
	 * attachments under marker lines (recursively for nested EML).
	 *
	 * @param EmlStructure $structure Parsed structure.
	 * @param int $depth Current recursion depth.
	 *
	 * @return string Flat plain-text output.
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public function flatten(EmlStructure $structure, int $depth = 0): string {
		$flattener = new EmlFlattener(
			toUtf8: fn (string $value): string => $this->ensureUtf8(value: $value)
		);

		return $flattener->flatten(structure: $structure, depth: $depth);
	}//end flatten()

	/**
	 * Extract the body parts.
	 *
	 * @param IMessage $message Parsed message.
	 *
	 * @return EmlBody
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-non-utf-8-body-parts-must-be-transcoded-to-utf-8-on-a-best-effort-basis
	 */
	private function extractBody(IMessage $message): EmlBody {
		return new EmlBody(
			plainText: $this->nonEmptyString(value: $message->getTextContent()),
			html: $this->nonEmptyString(value: $message->getHtmlContent())
		);
	}//end extractBody()

	/**
	 * Parse a nested EML found at a depth, or log that the depth limit is reached.
	 *
	 * @param string $bytes Decoded message bytes.
	 * @param int    $depth Depth of the message that holds the attachment.
	 *
	 * @return EmlStructure|null Null at the depth limit or on a parse failure.
	 */
	private function nestedEmlAt(string $bytes, int $depth): ?EmlStructure {
		if ($depth < self::MAX_DEPTH) {
			return $this->parseNestedEml(bytes: $bytes, depth: ($depth + 1));
		}

		$this->logger->debug(
			message: '[EmlParser] EML nesting depth limit reached',
			context: ['file' => __FILE__, 'line' => __LINE__, 'depth' => $depth]
		);
		return null;
	}//end nestedEmlAt()

	/**
	 * A header-derived value when it is a non-empty string, else null.
	 *
	 * @param string|null $value The value.
	 *
	 * @return string|null
	 */
	private function nonEmptyString(?string $value): ?string {
		if ($value !== null && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyString()

	/**
	 * Parse the bytes of a nested `message/rfc822` attachment.
	 *
	 * @param string $bytes Decoded message bytes.
	 * @param int $depth Recursion depth of the nested parse.
	 *
	 * @return EmlStructure|null Null on parse failure (the outer parse
	 *                           tolerates a malformed nested EML so the
	 *                           rest of the structure is still usable).
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	private function parseNestedEml(string $bytes, int $depth): ?EmlStructure {
		if ($bytes === '') {
			return null;
		}

		try {
			$message = $this->getParser()->parse(resource: $bytes, attached: false);
			return $this->parseMessage(message: $message, depth: $depth);
		} catch (Throwable $error) {
			$this->logger->debug(
				message: '[EmlParser] Nested EML parse failure (' . get_class($error) . ')',
				context: ['file' => __FILE__, 'line' => __LINE__, 'depth' => $depth]
			);
			return null;
		}
	}//end parseNestedEml()

	/**
	 * Ensure a string is UTF-8; transcode from detected encoding when needed.
	 *
	 * Per the spec, non-UTF-8 input SHOULD be transcoded via mb_detect_encoding
	 * + mb_convert_encoding. When detection or conversion fails, the raw
	 * bytes are returned unchanged so downstream consumers see at-least-
	 * something rather than an exception — but the failure is logged at
	 * error level per ADR-005's MUST-log on transcoding failure. Operators
	 * need visibility into garbled-character situations to triage
	 * encoding-sensitive senders.
	 *
	 * @param string $value Possibly-non-UTF-8 string.
	 *
	 * @return string UTF-8 string (or the raw input when detection fails).
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-non-utf-8-body-parts-must-be-transcoded-to-utf-8-on-a-best-effort-basis
	 */
	private function ensureUtf8(string $value): string {
		if (mb_check_encoding(value: $value, encoding: 'UTF-8') === true) {
			return $value;
		}

		$detected = mb_detect_encoding(string: $value, encodings: self::ENCODING_CANDIDATES, strict: true);
		if ($detected === false) {
			$this->logUndetectedEncoding(value: $value);
			return $value;
		}

		return $this->transcodeToUtf8(value: $value, from: $detected);
	}//end ensureUtf8()

	/**
	 * Log that the encoding of a non-UTF-8 string could not be detected.
	 *
	 * @param string $value The string, logged by length only.
	 *
	 * @return void
	 */
	private function logUndetectedEncoding(string $value): void {
		$this->logger->error(
			message: '[EmlParser] Non-UTF-8 input — encoding detection failed; returning raw bytes',
			context: ['file' => __FILE__, 'line' => __LINE__, 'value_bytes' => strlen($value), 'candidates' => self::ENCODING_CANDIDATES]
		);
	}//end logUndetectedEncoding()

	/**
	 * Transcode a string to UTF-8, logging and returning it unchanged when that fails.
	 *
	 * @param string $value The string.
	 * @param string $from  Its detected encoding.
	 *
	 * @return string UTF-8 string (or the raw input when transcoding fails).
	 */
	private function transcodeToUtf8(string $value, string $from): string {
		$converted = mb_convert_encoding(string: $value, to_encoding: 'UTF-8', from_encoding: $from);
		if (is_string(value: $converted) === true) {
			return $converted;
		}

		$this->logger->error(
			message: '[EmlParser] Non-UTF-8 input — transcoding to UTF-8 failed; returning raw bytes',
			context: ['file' => __FILE__, 'line' => __LINE__, 'value_bytes' => strlen($value), 'detected_from' => $from, 'target_encoding' => 'UTF-8']
		);
		return $value;
	}//end transcodeToUtf8()

	/**
	 * Sanitise a string for log output per ADR-005.
	 *
	 * Replaces patterns that match email addresses and quoted strings
	 * with `<redacted>` so log lines never carry PII derived from
	 * header / body content.
	 *
	 * @param string $message Potentially PII-bearing string.
	 *
	 * @return string Sanitised string safe to log.
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public static function sanitisePiiForLogging(string $message): string {
		$patterns = [
			// Email addresses.
			'/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
			// Quoted strings (likely names / subjects).
			'/"[^"]*"/',
			// Angle-bracketed values (likely addresses or message IDs).
			'/<[^>]+>/',
		];

		$result = $message;
		foreach ($patterns as $pattern) {
			$next = preg_replace(pattern: $pattern, replacement: '<redacted>', subject: $result);
			if (is_string(value: $next) === true) {
				$result = $next;
			}
		}

		return $result;
	}//end sanitisePiiForLogging()

	/**
	 * Lazily build the underlying mime parser.
	 *
	 * @return MailMimeParser
	 */
	private function getParser(): MailMimeParser {
		if ($this->parser === null) {
			$this->parser = new MailMimeParser();
		}

		return $this->parser;
	}//end getParser()
}//end class
