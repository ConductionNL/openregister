<?php

/**
 * OpenRegister Original Custody Files
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The files side of original custody: finds a file by id, and logs a copy whose original is missing.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */
class OriginalCustodyFiles {
	/**
	 * Constructor.
	 *
	 * @param IRootFolder     $rootFolder Resolves the files a custody row names.
	 * @param LoggerInterface $logger     Logs a copy whose original cannot be found.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A file by id, or null when it is gone.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return Node|null
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public function byId(int $fileId): ?Node {
		try {
			return ($this->rootFolder->getById($fileId)[0] ?? null);
		} catch (Throwable $unreachable) {
			return null;
		}
	}//end byId()

	/**
	 * Log that the original of a published redacted copy was not found beside it.
	 *
	 * @param File $copy The published redacted copy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public function reportMissingOriginal(File $copy): void {
		$this->logger->warning(
			message: '[OriginalCustodyService] The original of a published redacted copy was not found beside it; nothing is scheduled',
			context: ['copyFileId' => (int) $copy->getId()]
		);
	}//end reportMissingOriginal()
}//end class
