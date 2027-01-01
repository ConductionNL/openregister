<?php

/**
 * OfficeContainerReplacement
 *
 * Replaces words inside the text parts of a sanitised Office ZIP container
 * (ODT, spreadsheet, presentation).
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
use ZipArchive;

/**
 * Rewrites the text parts of a sanitised Office container in place and writes it as the job's output.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */
class OfficeContainerReplacement {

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
	 * Replace words inside a sanitised Office ZIP container's text parts.
	 *
	 * Used for the ODT path: the sanitised derivative is a valid ODT ZIP, so
	 * entity replacement is applied to the textual content parts in-place and
	 * the container is written to the original file's parent folder. This
	 * avoids the legacy raw-string-on-ZIP corruption path.
	 *
	 * @param DocumentReplacement $job The run; its sanitised source path is the ZIP container.
	 *
	 * @throws Exception If replacement fails.
	 *
	 * @return File The anonymised document.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function replace(DocumentReplacement $job): File {
		$this->rewriteContainer(job: $job);

		($this->removeExistingOutput)($job);

		$newFile = $this->writeContainerCopy(job: $job);

		$this->logger->info(
			message: '[DocumentProcessingHandler] Office container anonymised',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'outputFile' => $newFile->getPath(),
				'replacements' => count($job->replacements),
			]
		);

		return $newFile;
	}//end replace()

	/**
	 * Apply the replacements to the sanitised container in place.
	 *
	 * ODT text content lives in content.xml; styles/headers may also carry
	 * visible text. A spreadsheet's text is in its shared strings and, as
	 * inline strings, in its sheets; a presentation's is in its slides.
	 * Apply replacements to the text-bearing parts.
	 *
	 * @param DocumentReplacement $job The replacement job, with its sanitised source.
	 *
	 * @return void
	 *
	 * @throws Exception When the container cannot be opened.
	 */
	private function rewriteContainer(DocumentReplacement $job): void {
		$zip = new ZipArchive();
		if ($zip->open((string)$job->sanitizedSourcePath()) !== true) {
			throw new Exception('Failed to open sanitised Office container');
		}

		$this->replaceInContainerParts(zip: $zip, replacements: $job->replacements);
		$zip->close();
	}//end rewriteContainer()

	/**
	 * Write the rewritten container next to the source, as the job's output.
	 *
	 * @param DocumentReplacement $job The replacement job, with its rewritten sanitised source.
	 *
	 * @return File The new file.
	 *
	 * @throws Exception When the container cannot be read.
	 */
	private function writeContainerCopy(DocumentReplacement $job): File {
		$outputStream = fopen((string)$job->sanitizedSourcePath(), 'r');
		if ($outputStream === false) {
			throw new Exception('Failed to read sanitised Office container');
		}

		return $job->node->getParent()->newFile(path: $job->outputName, content: $outputStream);
	}//end writeContainerCopy()

	/**
	 * Apply a substitution map, case-insensitively, to every text-bearing part of an open container.
	 *
	 * @param ZipArchive            $zip          The open container.
	 * @param array<string, string> $replacements The substitution map.
	 *
	 * @return void
	 */
	private function replaceInContainerParts(ZipArchive $zip, array $replacements): void {
		foreach ($this->containerTextParts(zip: $zip) as $part) {
			$xml = $zip->getFromName($part);
			if ($xml === false) {
				continue;
			}

			foreach ($replacements as $original => $replacement) {
				$xml = str_ireplace((string)$original, $replacement, $xml);
			}

			$zip->addFromString($part, $xml);
		}
	}//end replaceInContainerParts()

	/**
	 * The text-bearing parts of an Office container, in package order.
	 *
	 * @param ZipArchive $zip The open container.
	 *
	 * @return list<string> The part names.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	private function containerTextParts(ZipArchive $zip): array {
		$parts = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name = (string)$zip->getNameIndex($index);
			if (in_array($name, ['content.xml', 'styles.xml', 'xl/sharedStrings.xml'], true) === true
				|| preg_match('#^(xl/worksheets/sheet|ppt/slides/slide)[0-9]+\.xml$#', $name) === 1
			) {
				$parts[] = $name;
			}
		}

		return $parts;
	}//end containerTextParts()

}//end class
