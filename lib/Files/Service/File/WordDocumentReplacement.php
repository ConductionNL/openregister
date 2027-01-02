<?php

/**
 * WordDocumentReplacement
 *
 * Replaces words in a Word document: a local copy of the source is edited and
 * saved as the job's output.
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
use Exception;
use OCP\Files\File;
use Psr\Log\LoggerInterface;

/**
 * Edits a local copy of a Word document and saves it beside the source.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class WordDocumentReplacement {

	/**
	 * Constructor.
	 *
	 * @param Closure         $removeExistingOutput Deletes a file already named like the job's output: fn (DocumentReplacement): void.
	 * @param LoggerInterface $logger               Logger.
	 */
	public function __construct(
		private readonly Closure $removeExistingOutput,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Replace words in a Word document.
	 *
	 * Copies the DOCX to a temporary file, lets {@see DocxTextReplacer} edit
	 * its text parts (body, headers, footers, notes, comments) in place, and
	 * saves the result as a new file in the same parent folder. When the run
	 * carries a sanitised source path, those cleaned bytes are edited instead
	 * of the original node content.
	 *
	 * @param DocumentReplacement $job The run.
	 *
	 * @return File The new file node with replaced content.
	 *
	 * @throws Exception If replacement fails.
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function replace(DocumentReplacement $job): File {
		$tempFile = tempnam(sys_get_temp_dir(), 'openregister_word_');
		if ($tempFile === false) {
			throw new Exception('Failed to create temporary file');
		}

		try {
			return $this->replaceInWordCopy(job: $job, tempFile: $tempFile);
		} catch (\Throwable $e) {
			throw $this->wordReplaceFailure(cause: $e);
		} finally {
			if (file_exists($tempFile) === true) {
				// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the tempnam() file this method created.
				unlink($tempFile);
			}
		}//end try
	}//end replace()

	/**
	 * Log a failed Word replacement and wrap it in the exception the caller throws.
	 *
	 * @param \Throwable $cause What went wrong.
	 *
	 * @return Exception The exception to throw, with $cause as its previous.
	 */
	private function wordReplaceFailure(\Throwable $cause): Exception {
		$this->logger->error(
			message: '[DocumentProcessingHandler] Failed to replace words in Word document: ' . $cause->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'exception' => $cause,
			]
		);
		return new Exception('Failed to replace words in Word document: ' . $cause->getMessage(), 0, $cause);
	}//end wordReplaceFailure()

	/**
	 * Fill a local copy with the run's source, replace its words and save it as the run's output.
	 *
	 * @param DocumentReplacement $job      The run.
	 * @param string              $tempFile The local copy to work on.
	 *
	 * @return File The new file node with replaced content.
	 *
	 * @throws Exception If the source cannot be copied.
	 */
	private function replaceInWordCopy(DocumentReplacement $job, string $tempFile): File {
		$this->fillLocalCopy(job: $job, tempFile: $tempFile);

		(new DocxTextReplacer())->replaceInFile(path: $tempFile, replacements: $job->replacements);

		($this->removeExistingOutput)($job);

		// Nextcloud closes the stream once the file is written.
		$newFile = $job->node->getParent()->newFile(path: $job->outputName, content: fopen($tempFile, 'r'));
		$this->logWordCopyWritten(job: $job, newFile: $newFile);

		return $newFile;
	}//end replaceInWordCopy()

	/**
	 * Log that a Word copy was written with its words replaced.
	 *
	 * @param DocumentReplacement $job     The replacement job.
	 * @param File                $newFile The written copy.
	 *
	 * @return void
	 */
	private function logWordCopyWritten(DocumentReplacement $job, File $newFile): void {
		$this->logger->debug(
			message: '[DocumentProcessingHandler] Words replaced in Word document',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'originalFile' => $job->node->getPath(),
				'outputFile' => $newFile->getPath(),
				'replacements' => count($job->replacements),
			]
		);
	}//end logWordCopyWritten()

	/**
	 * Fill a local copy with the run's source: the sanitised copy when there is one, else the node itself.
	 *
	 * @param DocumentReplacement $job      The run.
	 * @param string              $tempFile The local copy to fill.
	 *
	 * @return void
	 *
	 * @throws Exception If the sanitised source cannot be copied.
	 */
	private function fillLocalCopy(DocumentReplacement $job, string $tempFile): void {
		if ($job->sanitizedSourcePath() === null) {
			$this->copyNodeTo(node: $job->node, target: $tempFile);
		} elseif (copy($job->sanitizedSourcePath(), $tempFile) === false) {
			throw new Exception('Failed to copy sanitised source for processing');
		}
	}//end fillLocalCopy()

	/**
	 * Copy a file node's bytes into a local file.
	 *
	 * @param File   $node   The source file node.
	 * @param string $target The local file to fill.
	 *
	 * @return void
	 *
	 * @throws Exception When the source cannot be read or the target written.
	 */
	private function copyNodeTo(File $node, string $target): void {
		$stream = $node->fopen('r');
		$tempStream = fopen($target, 'w');
		if ($stream === false || $tempStream === false) {
			throw new Exception('Failed to open the document for processing');
		}

		stream_copy_to_stream($stream, $tempStream);
		fclose($tempStream);
		fclose($stream);
	}//end copyNodeTo()

}//end class
