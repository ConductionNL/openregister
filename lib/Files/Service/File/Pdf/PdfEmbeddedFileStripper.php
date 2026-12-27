<?php

/**
 * PdfEmbeddedFileStripper
 *
 * Strips the /EmbeddedFiles name tree for {@see PdfPayloadStripper}. In a
 * PDF/A-3 an embedded file whose /AFRelationship is /Source or /Data and
 * which the catalog /AF lists is the archival payload: it is kept and
 * returned. Every other embedded file is removed and counted.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\pdfvalue\PDFValueList;
use ddn\sapp\pdfvalue\PDFValueObject;

/**
 * Removes embedded files, keeping the archival attachments of a PDF/A-3.
 */
final class PdfEmbeddedFileStripper {

	/**
	 * Build the stripper.
	 *
	 * @param PdfValueReader $values Reads values out of the document.
	 */
	public function __construct(
		private readonly PdfValueReader $values = new PdfValueReader(),
	) {
	}//end __construct()

	/**
	 * Keep only the archival embedded files of a Names dictionary, counting the rest.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $names The Names dictionary, changed in place.
	 *
	 * @return array<int, array<string, mixed>>|null The kept attachments, or null when it has no EmbeddedFiles.
	 */
	public function stripEmbeddedFiles(PdfStripPass $pass, mixed $names): ?array {
		if (isset($names['EmbeddedFiles']) === false) {
			return null;
		}

		[$kept, $removed] = $this->partitionEmbeddedFiles(pass: $pass, node: $names['EmbeddedFiles']);
		$pass->count(kind: 'embeddedFilesRemoved', amount: $removed);
		$this->replaceEmbeddedFiles(names: $names, kept: $kept);
		return $kept;
	}//end stripEmbeddedFiles()

	/**
	 * Point /EmbeddedFiles at the kept attachments only, or drop it when none is kept.
	 *
	 * @param mixed                            $names The Names dictionary, changed in place.
	 * @param array<int, array<string, mixed>> $kept  The kept attachments.
	 *
	 * @return void
	 */
	private function replaceEmbeddedFiles(mixed $names, array $kept): void {
		if ($kept === []) {
			unset($names['EmbeddedFiles']);
			return;
		}

		$names['EmbeddedFiles'] = new PDFValueObject(['Names' => new PDFValueList($this->pairValues(kept: $kept))]);
	}//end replaceEmbeddedFiles()

	/**
	 * Split the embedded files into the archival ones kept and a count of the rest.
	 *
	 * @param PdfStripPass $pass The pass, which carries the object ids the catalog /AF lists.
	 * @param mixed        $node The /EmbeddedFiles name tree.
	 *
	 * @return array{0: list<array{name: string, key: string, reference: string, relationship: string}>, 1: int} Kept, and how many were removed.
	 */
	private function partitionEmbeddedFiles(PdfStripPass $pass, mixed $node): array {
		$kept = [];
		$removed = 0;
		foreach ($this->values->namePairs(doc: $pass->doc, node: $node) as $pair) {
			$attachment = $this->archivalAttachment(pass: $pass, pair: $pair);
			if ($attachment === null) {
				$removed++;
				continue;
			}

			$kept[] = $attachment;
		}

		return [$kept, $removed];

	}//end partitionEmbeddedFiles()

	/**
	 * The embedded file of one name-tree pair as a kept attachment, or null when it goes.
	 *
	 * Kept only when its file spec is listed in the catalog /AF and its
	 * /AFRelationship is an archival one.
	 *
	 * @param PdfStripPass               $pass The pass, which carries the object ids the catalog /AF lists.
	 * @param array{0: string, 1: mixed} $pair The name-tree key and the file spec.
	 *
	 * @return array{name: string, key: string, reference: string, relationship: string}|null
	 */
	private function archivalAttachment(PdfStripPass $pass, array $pair): ?array {
		[$key, $spec] = $pair;
		$specOid      = $this->values->references(value: $spec)[0] ?? null;
		[$fileSpec]   = $this->values->dictionary(doc: $pass->doc, value: $spec);
		$relationship = (string) $this->values->name(value: $fileSpec['AFRelationship'] ?? null);
		$archival = in_array($relationship, PdfPayloadStripper::PRESERVED_RELATIONSHIPS, true);
		if ($archival === false || $this->isAssociated(pass: $pass, specOid: $specOid) === false) {
			return null;
		}

		return [
			'name' => $this->values->text(value: $fileSpec['UF'] ?? ($fileSpec['F'] ?? $key)),
			'key' => (string) $key,
			'reference' => (string) $specOid . ' 0 R',
			'relationship' => $relationship,
		];
	}//end archivalAttachment()

	/**
	 * Whether a file spec is one the catalog /AF lists.
	 *
	 * @param PdfStripPass $pass    The pass, which carries the object ids the catalog /AF lists.
	 * @param int|null     $specOid The file spec's object id, null when it is inline.
	 *
	 * @return bool
	 */
	private function isAssociated(PdfStripPass $pass, ?int $specOid): bool {
		return $specOid !== null && in_array($specOid, $pass->associated, true) === true;
	}//end isAssociated()

	/**
	 * The name-tree values of the kept attachments, as a flat list.
	 *
	 * @param list<array{key: string, reference: string}> $kept The kept attachments.
	 *
	 * @return list<string> Key string and reference, alternating.
	 */
	private function pairValues(array $kept): array {
		$values = [];
		foreach ($kept as $attachment) {
			$values[] = '(' . addcslashes($attachment['key'], '()\\') . ')';
			$values[] = $attachment['reference'];
		}

		return $values;

	}//end pairValues()
}//end class
