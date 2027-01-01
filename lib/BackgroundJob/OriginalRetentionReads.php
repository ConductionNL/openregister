<?php

/**
 * OriginalRetentionReads — what the original-retention job reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;

/**
 * The collaborators {@see OriginalRetentionJob} reads with: the clock, the
 * custody rows, the object of each original and the original file itself.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */
final class OriginalRetentionReads {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ITimeFactory              $time       The clock.
	 * @param OriginalCustodyMapper     $custody    The custody rows.
	 * @param ObjectOperationsInterface $objects    Reads the object of each original, without audit.
	 * @param IRootFolder               $rootFolder Resolves the original.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public function __construct(
		public readonly ITimeFactory $time,
		public readonly OriginalCustodyMapper $custody,
		public readonly ObjectOperationsInterface $objects,
		public readonly IRootFolder $rootFolder,
	) {
	}//end __construct()
}//end class
