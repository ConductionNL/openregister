<?php

/**
 * PdfArchivalAttachments
 *
 * Sorts a PDF/A-3 document's embedded files into the archival attachments it keeps and the files it removes.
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

/**
 * Which embedded files are a PDF/A-3 container's archival payload.
 */
final class PdfArchivalAttachments {
	/**
	 * The /AFRelationship values that mark a PDF/A-3 archival attachment.
	 */
	private const PRESERVED = PdfPayloadStripper::PRESERVED_RELATIONSHIPS;

	/**
	 * Build the sorter.
	 *
	 * @param PdfObjectReader $reader Reads the name tree and the file specifications.
	 */
	public function __construct(
		private readonly PdfObjectReader $reader,
	) {
	}//end __construct()

	/**
	 * Split the embedded files into the archival ones kept and a count of the rest.
	 *
	 * @param PdfStripPass $pass The pass, which carries the object ids the catalog /AF lists.
	 * @param mixed        $node The /EmbeddedFiles name tree.
	 *
	 * @return array{0: list<array{name: string, key: string, reference: string, relationship: string}>, 1: int} Kept, and how many were removed.
	 */
	public function partition(PdfStripPass $pass, mixed $node): array {
		$kept = [];
		$removed = 0;
		foreach ($this->reader->namePairs(doc: $pass->doc, node: $node) as $pair) {
			$attachment = $this->archivalAttachment(pass: $pass, pair: $pair);
			if ($attachment === null) {
				$removed++;
				continue;
			}

			$kept[] = $attachment;
		}

		return [$kept, $removed];

	}//end partition()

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
		$specOid      = $this->reader->references(value: $spec)[0] ?? null;
		[$fileSpec]   = $this->reader->dictionary(doc: $pass->doc, value: $spec);
		$relationship = (string) $this->reader->name(value: $fileSpec['AFRelationship'] ?? null);
		if (in_array($relationship, self::PRESERVED, true) === false || $this->isAssociated(pass: $pass, specOid: $specOid) === false) {
			return null;
		}

		return [
			'name' => $this->reader->text(value: $fileSpec['UF'] ?? ($fileSpec['F'] ?? $key)),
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
	public function pairValues(array $kept): array {
		$values = [];
		foreach ($kept as $attachment) {
			$values[] = '(' . addcslashes($attachment['key'], '()\\') . ')';
			$values[] = $attachment['reference'];
		}

		return $values;

	}//end pairValues()
}//end class
