<?php

/**
 * OpenRegister record pdf reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUserSession;

/**
 * The signed-in user and the object service that reads with their rights.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfReader {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession              $userSession   The signed-in user.
	 * @param ObjectOperationsInterface $objectService Reads the record with the user's rights.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()
}//end class
