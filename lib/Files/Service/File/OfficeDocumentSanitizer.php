<?php

/**
 * OfficeDocumentSanitizer
 *
 * Orchestrates Office document (DOCX / ODT) sanitisation. Resolves the input
 * file via Nextcloud's IRootFolder, MIME-sniffs it, dispatches to the matching
 * per-format strategy on a temp copy, and returns the sanitised path plus an
 * audit report. The original Nextcloud file is never mutated.
 *
 * Sentinel: metadata fields scrubbed by the strategies are replaced with the
 * SENTINEL string. This is intentionally a tool brand (per design D5): it both
 * signals that the document was processed (in-file audit trail) and defends
 * against Word's "fill missing metadata on save" re-leak.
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

use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\DocxSanitizer;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMaskingSanitizerInterface;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OdtSanitizer;
use OCA\OpenRegister\Files\Service\File\Sanitizer\PptxSanitizer;
use OCA\OpenRegister\Files\Service\File\Sanitizer\SanitizationPaths;
use OCA\OpenRegister\Files\Service\File\Sanitizer\SanitizerInterface;
use OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxSanitizer;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\ITempManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dispatches Office document sanitisation to the correct per-format strategy.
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
class OfficeDocumentSanitizer {

	/**
	 * Sentinel value substituted for scrubbed metadata fields.
	 *
	 * Intentionally a tool brand (per design D5) — see class docblock.
	 *
	 * @var string
	 */
	public const SENTINEL = 'DocuDesk Anonymisation';

	/**
	 * Constructor.
	 *
	 * Strategies default to the built-in DOCX + ODT sanitisers so the service
	 * is autowire-friendly; tests MAY inject a custom strategy list.
	 *
	 * @param IRootFolder $rootFolder Root folder for file resolution.
	 * @param ITempManager $tempManager Temp file allocator (auto-cleans at request end).
	 * @param LoggerInterface $logger PII-free logger.
	 * @param SanitizerInterface[] $strategies Registered per-format strategies (override for DI / tests).
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ITempManager $tempManager,
		private readonly LoggerInterface $logger,
		private readonly array $strategies = [
			new DocxSanitizer(sentinel: self::SENTINEL),
			new OdtSanitizer(sentinel: self::SENTINEL),
			new XlsxSanitizer(sentinel: self::SENTINEL),
			new PptxSanitizer(sentinel: self::SENTINEL),
		],
	) {
	}//end __construct()

	/**
	 * Whether any registered strategy supports the given MIME type.
	 *
	 * @param string $mimeType The file MIME type.
	 *
	 * @return bool True when at least one strategy supports the format.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function isSanitizable(string $mimeType): bool {
		foreach ($this->strategies as $strategy) {
			if ($strategy->supports($mimeType) === true) {
				return true;
			}
		}

		return false;
	}//end isSanitizable()

	/**
	 * Sanitise the Nextcloud file identified by $fileId.
	 *
	 * Copies the file to a temp path, runs the matching strategy in-place on
	 * the copy, and returns the sanitised path plus the audit report. The
	 * original Nextcloud file is untouched.
	 *
	 * With a mask, a strategy that can mask metadata masks the descriptive
	 * fields with the run's substitution map instead of the sentinel
	 * (REQ-RRS-004); without one the run is unchanged.
	 *
	 * @param int               $fileId The Nextcloud file ID.
	 * @param MetadataMask|null $mask   The anonymisation run's substitution map, or null.
	 *
	 * @throws SanitizationException On unsupported MIME, encryption, corrupt
	 *                               zip, or internal failure.
	 *
	 * @return SanitizationResult The sanitised path and audit report.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function sanitize(int $fileId, ?MetadataMask $mask = null): SanitizationResult {
		$file     = $this->resolveFile(fileId: $fileId);
		$mimeType = $file->getMimeType();
		$strategy = $this->resolveStrategy(mimeType: $mimeType);
		$tempPath = $this->allocateTemp(mimeType: $mimeType);

		$this->copyToTemp(stream: $file->fopen('r'), tempPath: $tempPath);
		$report = $this->runGuarded(strategy: $strategy, copy: ['path' => $tempPath, 'mask' => $mask]);

		$this->logger->info(
			message: '[OfficeDocumentSanitizer] Document sanitised',
			context: ['fileId' => $fileId, 'mimeType' => $mimeType, 'strategy' => $strategy::class, 'counts' => $report->jsonSerialize()]
		);

		return new SanitizationResult(path: $tempPath, report: $report);
	}//end sanitize()

	/**
	 * Resolve the Nextcloud file behind a file ID.
	 *
	 * @param int $fileId The Nextcloud file ID.
	 *
	 * @throws SanitizationException When the ID resolves to nothing or to a folder.
	 *
	 * @return File The file to sanitise.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function resolveFile(int $fileId): File {
		$nodes = $this->rootFolder->getById($fileId);
		if (count($nodes) === 0) {
			throw $this->unsupported(message: 'Sanitisation target file could not be resolved');
		}

		if (($nodes[0] instanceof File) === false) {
			throw $this->unsupported(message: 'Sanitisation target is not a file');
		}

		return $nodes[0];
	}//end resolveFile()

	/**
	 * Allocate the temp file the strategy works on.
	 *
	 * @param string $mimeType The file MIME type (decides the extension).
	 *
	 * @throws SanitizationException When no temp file can be allocated.
	 *
	 * @return string The temp path.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function allocateTemp(string $mimeType): string {
		$tempPath = $this->tempManager->getTemporaryFile($this->extensionForMime(mimeType: $mimeType));
		if ($tempPath === false) {
			throw $this->internal(message: 'Could not allocate a temporary file for sanitisation');
		}

		return $tempPath;
	}//end allocateTemp()

	/**
	 * Run the strategy in place on the temp copy, masking metadata when the
	 * run brings a mask and the strategy can mask, and wrap any failure that
	 * is not already a SanitizationException as an internal one.
	 *
	 * @param SanitizerInterface                          $strategy The resolved strategy.
	 * @param array{path: string, mask: MetadataMask|null} $copy     The temp copy, and the run's substitution map or null.
	 *
	 * @throws SanitizationException On any strategy failure.
	 *
	 * @return SanitizationReport The strategy's report.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	private function runGuarded(SanitizerInterface $strategy, array $copy): SanitizationReport {
		['path' => $tempPath, 'mask' => $mask] = $copy;
		try {
			if ($mask !== null && $strategy instanceof MetadataMaskingSanitizerInterface) {
				return $strategy->sanitizeMasked(paths: SanitizationPaths::inPlace(path: $tempPath), mask: $mask);
			}

			return $strategy->sanitize($tempPath, $tempPath);
		} catch (SanitizationException $e) {
			throw $e;
		} catch (Throwable $e) {
			throw $this->internal(message: 'Sanitisation surgery failed', previous: $e);
		}
	}//end runGuarded()

	/**
	 * An unsupported-MIME sanitisation failure.
	 *
	 * @param string $message The failure message.
	 *
	 * @return SanitizationException The exception to throw.
	 */
	private function unsupported(string $message): SanitizationException {
		return new SanitizationException(reason: SanitizationException::REASON_UNSUPPORTED_MIME, message: $message);
	}//end unsupported()

	/**
	 * An internal sanitisation failure.
	 *
	 * @param string         $message  The failure message.
	 * @param Throwable|null $previous The cause, if any.
	 *
	 * @return SanitizationException The exception to throw.
	 */
	private function internal(string $message, ?Throwable $previous = null): SanitizationException {
		return new SanitizationException(
			reason: SanitizationException::REASON_INTERNAL,
			message: $message,
			previous: $previous
		);
	}//end internal()

	/**
	 * Resolve the first strategy supporting the MIME type.
	 *
	 * @param string $mimeType The file MIME type.
	 *
	 * @throws SanitizationException When no strategy supports the MIME type.
	 *
	 * @return SanitizerInterface The matching strategy.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function resolveStrategy(string $mimeType): SanitizerInterface {
		foreach ($this->strategies as $strategy) {
			if ($strategy->supports($mimeType) === true) {
				return $strategy;
			}
		}

		throw new SanitizationException(
			reason: SanitizationException::REASON_UNSUPPORTED_MIME,
			message: sprintf('No sanitiser strategy for MIME type: %s', $mimeType)
		);
	}//end resolveStrategy()

	/**
	 * Map a supported MIME type to a temp-file extension.
	 *
	 * @param string $mimeType The file MIME type.
	 *
	 * @return string The extension (with leading dot).
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function extensionForMime(string $mimeType): string {
		if ($mimeType === 'application/vnd.oasis.opendocument.text') {
			return '.odt';
		}

		if ($mimeType === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') {
			return '.xlsx';
		}

		if ($mimeType === 'application/vnd.openxmlformats-officedocument.presentationml.presentation') {
			return '.pptx';
		}

		return '.docx';
	}//end extensionForMime()

	/**
	 * Copy a read stream into the temp path via stream copy.
	 *
	 * @param resource|false $stream The source read stream.
	 * @param string $tempPath The destination temp path.
	 *
	 * @throws SanitizationException When the stream or temp file cannot be opened.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function copyToTemp($stream, string $tempPath): void {
		if (is_resource($stream) === false) {
			throw $this->internal(message: 'Could not open source file stream for sanitisation');
		}

		$tempStream = fopen($tempPath, 'w');
		if ($tempStream === false) {
			fclose($stream);
			throw $this->internal(message: 'Could not open temporary file for writing');
		}

		stream_copy_to_stream($stream, $tempStream);
		fclose($tempStream);
		fclose($stream);
	}//end copyToTemp()
}//end class
