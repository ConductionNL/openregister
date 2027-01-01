<?php

/**
 *  * EmlAttachmentReader — builds the attachments of a parsed message.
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

use Closure;
use ZBateson\MailMimeParser\IMessage;

/**
 * Walks attachment parts and builds {@see EmlAttachment} objects for {@see EmlParser}.
 *
 * A nested `message/rfc822` part is parsed through the closure the parser
 * passes in, so the reader holds no parser or logger.
 *
 * @spec openspec/specs/text-extraction-eml/spec.md
 */
final class EmlAttachmentReader {
	/**
	 * Constructor.
	 *
	 * @param Closure $nestedParse Reads nested EML bytes: fn(string $bytes, int $depth): ?EmlStructure.
	 */
	public function __construct(
		private readonly Closure $nestedParse,
	) {
	}//end __construct()

	/**
	 * Walk attachment parts and build `EmlAttachment` objects.
	 *
	 * @param IMessage $message Parsed message.
	 * @param int $depth Current recursion depth (root = 0).
	 *
	 * @return array<int, EmlAttachment>
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	public function read(IMessage $message, int $depth): array {
		$result = [];
		$position = 0;
		foreach ($message->getAllAttachmentParts() as $part) {
			$position++;
			$result[] = $this->buildAttachment(
				attachment: new EmlAttachmentPart(part: $part, position: $position, depth: $depth)
			);
		}

		return $result;
	}//end read()

	/**
	 * Build a single `EmlAttachment` from a MIME part.
	 *
	 * @param EmlAttachmentPart $attachment The part, its position and the current recursion depth.
	 *
	 * @return EmlAttachment
	 *
	 * @spec openspec/specs/text-extraction-eml/spec.md#requirement-extracteml-and-parseemlstructured-must-not-log-pii-adr-005
	 */
	private function buildAttachment(EmlAttachmentPart $attachment): EmlAttachment {
		$mimeType = (string)($attachment->part->getContentType(default: 'application/octet-stream') ?? 'application/octet-stream');
		$filename = $this->resolveFilename(attachment: $attachment);
		$bytes = (string)($attachment->part->getContent() ?? '');
		$nestedEml = null;
		if (strtolower(string: $mimeType) === 'message/rfc822') {
			$nestedEml = ($this->nestedParse)($bytes, $attachment->depth);
		}

		return new EmlAttachment(
			file: new EmlAttachmentFile(filename: $filename, mimeType: $mimeType, content: $bytes),
			isInline: strtolower(string: (string)$attachment->part->getContentDisposition(default: 'attachment')) === 'inline',
			contentId: $this->stripAngleBrackets(raw: $attachment->part->getContentId()),
			nestedEml: $nestedEml
		);
	}//end buildAttachment()

	/**
	 * Filename resolution: Content-Disposition `filename` → Content-Type
	 * `name` → generated `attachment-<position>`.
	 *
	 * Output is sanitised against path-traversal: `basename()` strips any
	 * directory components and `..` sequences a malicious sender may have
	 * encoded into the filename, and a regex strips path separators that
	 * survive on platforms where basename() does not (`\\` on POSIX).
	 * Consumers writing this name to disk (`eml-pdf-assembly` materialises
	 * attachments to a holding directory) MUST be able to use the value
	 * directly as a leaf filename without further validation.
	 *
	 * @param EmlAttachmentPart $attachment Source part and its 1-indexed multipart position.
	 *
	 * @return string Always non-empty, always free of path components.
	 */
	private function resolveFilename(EmlAttachmentPart $attachment): string {
		$sanitised = $this->sanitiseFilename(raw: ($this->rawFilename(attachment: $attachment) ?? ''));
		if ($sanitised === '') {
			return 'attachment-' . $attachment->position;
		}

		return $sanitised;
	}//end resolveFilename()

	/**
	 * The sender's filename: Content-Disposition `filename`, else Content-Type `name`.
	 *
	 * @param EmlAttachmentPart $attachment Source part.
	 *
	 * @return string|null The unsanitised name, or null when the part has none.
	 */
	private function rawFilename(EmlAttachmentPart $attachment): ?string {
		return $this->nonEmptyString(value: $attachment->part->getFilename()) ?? $this->contentTypeName(attachment: $attachment);
	}//end rawFilename()

	/**
	 * The Content-Type `name` parameter of a part, when the part exposes it.
	 *
	 * @param EmlAttachmentPart $attachment Source part.
	 *
	 * @return string|null The name, or null.
	 */
	private function contentTypeName(EmlAttachmentPart $attachment): ?string {
		$part = $attachment->part;
		if (method_exists(object_or_class: $part, method: 'getHeaderParameter') === false) {
			return null;
		}

		// Positional args here: zbateson's IMessagePart subclasses
		// expose getHeaderParameter but the interface does not, so
		// PHPStan analyses against a generic stdClass fallback and
		// would reject named-parameter calls.
		return $this->nonEmptyString(value: $part->getHeaderParameter('Content-Type', 'name'));
	}//end contentTypeName()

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
	 * Strip any path components from a sender-controlled filename.
	 *
	 * `basename()` handles platform-native separators (`/` on POSIX,
	 * `\` on Windows); the follow-up regex covers the cross-platform
	 * case where a malicious sender embeds `\` in a filename on a
	 * POSIX host. Whitespace is trimmed and pure-dot residue (`.`,
	 * `..`, `...`) is collapsed to an empty string so traversal
	 * sequences cannot survive as the entire filename — but a genuine
	 * leading dot on a dotfile (e.g. `.htaccess`) is preserved, since
	 * the dot is meaningful filename content rather than traversal.
	 *
	 * @param string $raw Sender-controlled candidate filename.
	 *
	 * @return string Leaf-only filename (may be empty if input had no
	 *                non-separator content).
	 */
	private function sanitiseFilename(string $raw): string {
		// Normalise Windows-style separators FIRST so basename() — which on
		// POSIX hosts only splits on `/` — can correctly strip the
		// directory components a sender embedded with `\`.
		$normalised = (string)preg_replace(pattern: '#\\\\+#', replacement: '/', subject: $raw);
		$leaf = trim(string: basename(path: $normalised), characters: " \t\n\r\0\x0B");
		if ($leaf === '' || preg_match(pattern: '/^\.+$/', subject: $leaf) === 1) {
			return '';
		}

		return $leaf;
	}//end sanitiseFilename()

	/**
	 * Strip surrounding angle brackets from a Content-ID value.
	 *
	 * @param string|null $raw Raw header value.
	 *
	 * @return string|null
	 */
	private function stripAngleBrackets(?string $raw): ?string {
		if ($raw === null) {
			return null;
		}

		$trimmed = trim(string: $raw, characters: " \t\n\r\0\x0B<>");
		if ($trimmed === '') {
			return null;
		}

		return $trimmed;
	}//end stripAngleBrackets()
}//end class
