<?php

/**
 * EmlAttachmentRedactions
 *
 * Redacts the Word and PDF attachments of an e-mail message through the
 * existing per-format document redactor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use Closure;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the attachments of one e-mail message through the document redactor.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */
class EmlAttachmentRedactions {

	/**
	 * Constructor.
	 *
	 * @param Closure         $replaceDocument Redacts one document job: fn (DocumentReplacement): File.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		private readonly Closure $replaceDocument,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The redactor of one e-mail message: its parts and headers take the map, its
	 * Word and PDF attachments go through the existing redactor.
	 *
	 * @param File                  $message      The message file the attachments are materialised beside.
	 * @param array<string, string> $replacements The value-to-placeholder map.
	 *
	 * @return EmlRedactor The redactor.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md
	 */
	public function redactorFor(File $message, array $replacements): EmlRedactor {
		return new EmlRedactor(
			replacements: $replacements,
			documents: fn (EmlAttachment $attachment, int $index): ?string => $this->redactBytes(
				message: $message,
				attachment: $attachment,
				replacements: $replacements,
				index: $index
			),
			logger: $this->logger
		);
	}//end redactorFor()

	/**
	 * Run one Word or PDF attachment through the existing redactor and hand back its bytes.
	 *
	 * The decoded bytes are written beside the message under a unique name,
	 * redacted to a second file, read and both files removed, whatever happens.
	 *
	 * @param File                  $message      The message the attachment came from.
	 * @param EmlAttachment         $attachment   The attachment.
	 * @param array<string, string> $replacements The message's map.
	 * @param int                   $index        The attachment's position.
	 *
	 * @return string|null The redacted bytes, or null when there are none.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	public function redactBytes(File $message, EmlAttachment $attachment, array $replacements, int $index): ?string {
		$extension = $this->attachmentExtension(attachment: $attachment);
		$stem      = self::attachmentStem(message: $message, index: $index);
		$source = null;
		$output = null;
		try {
			$source = $message->getParent()->newFile($stem . '.' . $extension, $attachment->content);
			$job    = new DocumentReplacement(node: $source, replacements: $replacements, outputName: $stem . '_anonymized.' . $extension);
			$output = ($this->replaceDocument)($job->withPdfOptions(strict: true, preserveStructure: null));

			return self::stringContentOf(file: $output);
		} finally {
			$this->removeTemporaryAttachmentFiles(files: [$output, $source], index: $index);
		}
	}//end redactBytes()

	/**
	 * The unique hidden name stem for one attachment's temporary files beside its message.
	 *
	 * @param File $message The message the attachment came from.
	 * @param int  $index   The attachment's position.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	private static function attachmentStem(File $message, int $index): string {
		return '.eml-attachment-' . $message->getId() . '-' . $index . '-' . bin2hex(random_bytes(4));
	}//end attachmentStem()

	/**
	 * A file's content when it reads as a string, else null.
	 *
	 * @param File $file The file.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md#requirement-each-attachment-must-be-redacted-by-the-matching-existing-per-format-redactor-on-its-decoded-bytes
	 */
	private static function stringContentOf(File $file): ?string {
		$content = $file->getContent();
		if (is_string($content) === false) {
			return null;
		}

		return $content;
	}//end stringContentOf()

	/**
	 * The extension an attachment is redacted under: its own, else docx for a Word type, else pdf.
	 *
	 * @param EmlAttachment $attachment The attachment.
	 *
	 * @return string The extension.
	 */
	private function attachmentExtension(EmlAttachment $attachment): string {
		$extension = strtolower(pathinfo($attachment->filename, PATHINFO_EXTENSION));
		if ($extension !== '') {
			return $extension;
		}

		if (str_contains(strtolower($attachment->mimeType), 'word') === true) {
			return 'docx';
		}

		return 'pdf';
	}//end attachmentExtension()

	/**
	 * Remove the temporary files of one attachment, logging any that cannot be removed.
	 *
	 * @param array<int, File|null> $files The files; null where none was written.
	 * @param int                   $index The attachment's position.
	 *
	 * @return void
	 */
	private function removeTemporaryAttachmentFiles(array $files, int $index): void {
		foreach ($files as $temporary) {
			try {
				$temporary?->delete();
			} catch (Throwable $e) {
				$this->logger->warning(
					message: '[DocumentProcessingHandler] A temporary attachment file could not be removed',
					context: ['index' => $index, 'error' => $e::class]
				);
			}
		}
	}//end removeTemporaryAttachmentFiles()

}//end class
