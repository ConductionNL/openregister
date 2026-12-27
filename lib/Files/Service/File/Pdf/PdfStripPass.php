<?php

/**
 * PdfStripPass
 *
 * One run of {@see PdfPayloadStripper} over one document: the document it
 * mutates, the object ids the catalog /AF lists when the document is a
 * PDF/A-3, and the counts of what was removed and kept so far.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;

/**
 * The document, the associated file ids and the running counts of one strip.
 */
final class PdfStripPass {

	/**
	 * How many of each kind were removed so far.
	 *
	 * @var array{annotationsRemoved: int, embeddedFilesRemoved: int, javascriptRemoved: int,
	 *     openActionsRemoved: int, additionalActionsRemoved: int}
	 */
	private array $removed = [
		'annotationsRemoved' => 0,
		'embeddedFilesRemoved' => 0,
		'javascriptRemoved' => 0,
		'openActionsRemoved' => 0,
		'additionalActionsRemoved' => 0,
	];

	/**
	 * The archival attachments kept so far.
	 *
	 * @var list<array{name: string, relationship: string}>
	 */
	private array $preserved = [];

	/**
	 * Start a pass.
	 *
	 * @param PDFDoc    $doc        The document, mutated in place.
	 * @param list<int> $associated The object ids the catalog /AF lists; empty outside a PDF/A-3,
	 *                              which keeps no attachment.
	 */
	public function __construct(
		public readonly PDFDoc $doc,
		public readonly array $associated,
	) {
	}//end __construct()

	/**
	 * Count removals of one kind.
	 *
	 * @param string $kind The kind: annotations-, embeddedFiles-, javascript-, openActions- or additionalActionsRemoved.
	 * @param int    $amount How many were removed.
	 *
	 * @phpstan-param 'annotationsRemoved'|'embeddedFilesRemoved'|'javascriptRemoved'|'openActionsRemoved'|'additionalActionsRemoved' $kind
	 *
	 * @return void
	 */
	public function count(string $kind, int $amount = 1): void {
		$this->removed[$kind] += $amount;
	}//end count()

	/**
	 * Record an archival attachment that was kept.
	 *
	 * @param array{name: string, relationship: string} $attachment The kept attachment.
	 *
	 * @return void
	 */
	public function preserve(array $attachment): void {
		$this->preserved[] = ['name' => $attachment['name'], 'relationship' => $attachment['relationship']];
	}//end preserve()

	/**
	 * Remove a dictionary's additional actions (/AA), counting them.
	 *
	 * @param mixed $value The dictionary, changed in place.
	 *
	 * @return bool Whether /AA was removed.
	 */
	public function dropAdditionalActions(mixed $value): bool {
		if (isset($value['AA']) === false) {
			return false;
		}

		unset($value['AA']);
		$this->count(kind: 'additionalActionsRemoved');
		return true;
	}//end dropAdditionalActions()

	/**
	 * What was removed and kept.
	 *
	 * @return array{annotationsRemoved: int, embeddedFilesRemoved: int, javascriptRemoved: int,
	 *     openActionsRemoved: int, additionalActionsRemoved: int,
	 *     preservedAttachments: list<array{name: string, relationship: string}>} The counts.
	 */
	public function counts(): array {
		return array_merge($this->removed, ['preservedAttachments' => $this->preserved]);
	}//end counts()
}//end class
