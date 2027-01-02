<?php

/**
 * EmlRedactor — redacts a parsed e-mail message on its decoded content.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DateTimeInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Applies one value-to-placeholder map to every part of a parsed message.
 *
 * The body (plain and html), the display headers and every attachment share
 * the map, so a person carries the same placeholder throughout. Text-like
 * attachments are redacted here; Word and PDF attachments go to the document
 * redactor the caller hands in; a nested message recurses on the structure the
 * parser already built (its depth cap applies). Anything else is flagged
 * unsupported and its content dropped, and so is any attachment whose
 * redactor fails: nothing is ever handed back unredacted.
 *
 * Logging names indexes, MIME types and depths only, never content.
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */
final class EmlRedactor {

	/**
	 * Constructor.
	 *
	 * @param array<string, string>                          $replacements Needle to placeholder, shared by every part.
	 * @param callable(EmlAttachment, int): (string|null)     $documents    Redacts a Word or PDF attachment's bytes; null when it cannot.
	 * @param LoggerInterface                                $logger       Logger (no content).
	 */
	public function __construct(
		private readonly array $replacements,
		private readonly mixed $documents,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Redact a parsed message, recursively for nested messages.
	 *
	 * @param EmlStructure $structure The parsed message.
	 * @param int          $depth     Its nesting depth (the root is 0).
	 *
	 * @return AnonymisedEmlStructure
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-message-rfc822-inputs-must-not-be-redacted-via-the-raw-text-fallback
	 */
	public function redact(EmlStructure $structure, int $depth = 0): AnonymisedEmlStructure {
		$body = new AnonymisedEmlBody(
			plain: $this->text(text: $structure->body->plainText),
			html: $this->text(text: $structure->body->html)
		);

		[$attachments, $inlineImages] = $this->redactedAttachments(structure: $structure, depth: $depth);

		return new AnonymisedEmlStructure(
			headers: $this->headers(headers: $structure->headers),
			body: $body,
			attachments: $attachments,
			inlineImages: $inlineImages
		);
	}//end redact()

	/**
	 * Every attachment redacted in order, and the redacted inline images by content id.
	 *
	 * @param EmlStructure $structure The parsed message.
	 * @param int          $depth     The message's nesting depth.
	 *
	 * @return array{0: list<AnonymisedEmlAttachment>, 1: array<string, string>} The attachments, then the inline images.
	 */
	private function redactedAttachments(EmlStructure $structure, int $depth): array {
		$attachments  = [];
		$inlineImages = [];
		foreach (array_values($structure->attachments) as $index => $attachment) {
			$redacted      = $this->attachment(attachment: $attachment, where: ['depth' => $depth, 'index' => $index]);
			$attachments[] = $redacted;
			if ($attachment->isInline === true && $attachment->contentId !== null && $redacted->redactedContent !== null) {
				$inlineImages[$attachment->contentId] = $redacted->redactedContent;
			}
		}

		return [$attachments, $inlineImages];
	}//end redactedAttachments()

	/**
	 * Apply the map to a decoded text, case-insensitively; null stays null.
	 *
	 * The needles are applied longest first by the caller's map order, as the
	 * other redactors do.
	 *
	 * @param string|null $text The decoded text.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-both-body-parts-and-the-display-headers-must-be-redacted-with-the-shared-replacement-map
	 */
	public function text(?string $text): ?string {
		if ($text === null) {
			return null;
		}

		return $this->replaced(text: $text);
	}//end text()

	/**
	 * A text with every non-empty needle replaced by its placeholder, case-insensitively.
	 *
	 * @param string $text The decoded text.
	 *
	 * @return string
	 */
	private function replaced(string $text): string {
		foreach ($this->replacements as $needle => $placeholder) {
			$needle = (string)$needle;
			if ($needle !== '') {
				$text = str_ireplace($needle, $placeholder, $text);
			}
		}

		return $text;
	}//end replaced()

	/**
	 * The display headers, redacted; the date as ISO 8601 text.
	 *
	 * @param array<string, mixed> $headers The parsed headers.
	 *
	 * @return array{from: string, to: list<string>, cc: list<string>, replyTo: string, subject: string, date: string}
	 */
	private function headers(array $headers): array {
		$dateText = self::dateText(date: ($headers['date'] ?? null));

		return [
			'from' => (string)$this->text(text: (string)($headers['from'] ?? '')),
			'to' => $this->textList(values: (array)($headers['to'] ?? [])),
			'cc' => $this->textList(values: (array)($headers['cc'] ?? [])),
			'replyTo' => (string)$this->text(text: (string)($headers['replyTo'] ?? '')),
			'subject' => (string)$this->text(text: (string)($headers['subject'] ?? '')),
			'date' => (string)$this->text(text: $dateText),
		];
	}//end headers()

	/**
	 * The Date header as text: ISO 8601 for a parsed date, the raw string otherwise, empty when absent.
	 *
	 * @param mixed $date The parsed Date header.
	 *
	 * @return string
	 */
	private static function dateText(mixed $date): string {
		if ($date instanceof DateTimeInterface) {
			return $date->format('c');
		}

		if (is_string($date) === true) {
			return $date;
		}

		return '';
	}//end dateText()

	/**
	 * A list of header values, each redacted.
	 *
	 * @param array<mixed> $values The values.
	 *
	 * @return list<string>
	 */
	private function textList(array $values): array {
		return array_values(array_map(fn ($value): string => (string)$this->text(text: (string)$value), $values));
	}//end textList()

	/**
	 * Redact one attachment, or flag it unsupported with no content.
	 *
	 * @param EmlAttachment $attachment The attachment.
	 * @param array{depth: int, index: int} $where The depth of the message carrying it, and its position for the log.
	 *
	 * @return AnonymisedEmlAttachment
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	private function attachment(EmlAttachment $attachment, array $where): AnonymisedEmlAttachment {
		$mimeType = strtolower(trim($attachment->mimeType));
		$extension = strtolower(pathinfo($attachment->filename, PATHINFO_EXTENSION));

		if (self::isMessage(mimeType: $mimeType, extension: $extension) === true) {
			$nested = $this->nestedMessage(attachment: $attachment, depth: $where['depth']);
			return ($nested ?? $this->unsupported(attachment: $attachment, where: $where + ['reason' => 'nested message beyond the depth cap']));
		}

		if (self::isText(mimeType: $mimeType, extension: $extension) === true) {
			return $this->supported(attachment: $attachment, content: (string)$this->text(text: $attachment->content));
		}

		if (self::isDocument(mimeType: $mimeType, extension: $extension) === true) {
			return $this->document(attachment: $attachment, where: $where);
		}

		return $this->unsupported(attachment: $attachment, where: $where + ['reason' => 'no redactor for this format']);
	}//end attachment()

	/**
	 * An attached message, redacted one level deeper; null when the parser stopped at the depth cap and kept no message.
	 *
	 * @param EmlAttachment $attachment The attached message.
	 * @param int           $depth      The depth of the message that carries it.
	 *
	 * @return AnonymisedEmlAttachment|null
	 */
	private function nestedMessage(EmlAttachment $attachment, int $depth): ?AnonymisedEmlAttachment {
		if ($attachment->nestedEml === null) {
			return null;
		}

		return new AnonymisedEmlAttachment(
			filename: (string)$this->text(text: $attachment->filename),
			mimeType: $attachment->mimeType,
			content: new AnonymisedEmlContent(nestedEml: $this->redact(structure: $attachment->nestedEml, depth: $depth + 1))
		);
	}//end nestedMessage()

	/**
	 * Whether an attachment is a nested message.
	 *
	 * @param string $mimeType  The lower-cased MIME type.
	 * @param string $extension The lower-cased file extension.
	 *
	 * @return bool
	 */
	private static function isMessage(string $mimeType, string $extension): bool {
		return $mimeType === 'message/rfc822' || $extension === 'eml';
	}//end isMessage()

	/**
	 * Whether an attachment is plain text: a text type, or an octet stream with a text extension.
	 *
	 * @param string $mimeType  The lower-cased MIME type.
	 * @param string $extension The lower-cased file extension.
	 *
	 * @return bool
	 */
	private static function isText(string $mimeType, string $extension): bool {
		return in_array($mimeType, self::kinds()['text']['types'], true) === true
			|| ($mimeType === 'application/octet-stream' && in_array($extension, self::kinds()['text']['extensions'], true) === true);
	}//end isText()

	/**
	 * Whether an attachment is a Word or PDF document, by type or by extension.
	 *
	 * @param string $mimeType  The lower-cased MIME type.
	 * @param string $extension The lower-cased file extension.
	 *
	 * @return bool
	 */
	private static function isDocument(string $mimeType, string $extension): bool {
		$document = self::kinds()['document'];
		return in_array($mimeType, $document['types'], true) === true || in_array($extension, $document['extensions'], true) === true;
	}//end isDocument()

	/**
	 * A Word or PDF attachment through the document redactor; unsupported when it fails.
	 *
	 * @param EmlAttachment $attachment The attachment.
	 * @param array{depth: int, index: int} $where The depth of the message carrying it, and its position for the log.
	 *
	 * @return AnonymisedEmlAttachment
	 */
	private function document(EmlAttachment $attachment, array $where): AnonymisedEmlAttachment {
		try {
			$content = ($this->documents)($attachment, $where['index']);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[EmlRedactor] An attachment could not be redacted; its content is dropped',
				context: ['index' => $where['index'], 'mimeType' => $attachment->mimeType, 'depth' => $where['depth'], 'error' => $e::class]
			);
			$content = null;
		}

		if (is_string($content) === false) {
			return $this->unsupported(attachment: $attachment, where: $where + ['reason' => 'the redactor gave no output']);
		}

		return $this->supported(attachment: $attachment, content: $content);
	}//end document()

	/**
	 * A redacted attachment entry.
	 *
	 * @param EmlAttachment $attachment The attachment.
	 * @param string        $content    Its redacted bytes.
	 *
	 * @return AnonymisedEmlAttachment
	 */
	private function supported(EmlAttachment $attachment, string $content): AnonymisedEmlAttachment {
		return new AnonymisedEmlAttachment(
			filename: (string)$this->text(text: $attachment->filename),
			mimeType: $attachment->mimeType,
			content: new AnonymisedEmlContent(redactedContent: $content)
		);
	}//end supported()

	/**
	 * An attachment entry without content, flagged unsupported.
	 *
	 * @param EmlAttachment                                   $attachment The attachment.
	 * @param array{depth: int, index: int, reason: string} $where      The depth of the message carrying it, and its
	 *                                                                  position and why, for the log.
	 *
	 * @return AnonymisedEmlAttachment
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-unsupported-attachment-formats-must-be-flagged-and-their-content-dropped
	 */
	private function unsupported(EmlAttachment $attachment, array $where): AnonymisedEmlAttachment {
		$this->logger->info(
			message: '[EmlRedactor] Attachment flagged unsupported, content dropped',
			context: ['index' => $where['index'], 'mimeType' => $attachment->mimeType, 'depth' => $where['depth'], 'reason' => $where['reason']]
		);

		return new AnonymisedEmlAttachment(
			filename: (string)$this->text(text: $attachment->filename),
			mimeType: $attachment->mimeType,
			content: new AnonymisedEmlContent(unsupported: true)
		);
	}//end unsupported()

	/**
	 * The attachment kinds, read once per process from eml-redactor-kinds.json beside this class.
	 *
	 * `text` holds the MIME types redacted here as text and the extensions that count as text when
	 * the MIME type is generic; `document` the MIME types and extensions the document redactor
	 * handles (the Word and PDF paths).
	 *
	 * @return array<string, array<string, list<string>>> The kinds, each with its `types` and `extensions`.
	 */
	private static function kinds(): array {
		static $kinds = null;
		if ($kinds === null) {
			$kinds = json_decode((string) file_get_contents(__DIR__ . '/eml-redactor-kinds.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $kinds;
	}//end kinds()
}//end class
