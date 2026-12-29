<?php

/**
 * OpenRegister shared with me reading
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

use Psr\Log\LoggerInterface;

/**
 * The rows of the objects shared with the caller and the logger of a failed read.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */
final class SharedWithMeReading {
	/**
	 * Bundle the services.
	 *
	 * @param SharedWithMeRows $rows   The granted objects the caller can still read, as rows.
	 * @param LoggerInterface  $logger Logs a failed read without its data.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
	 */
	public function __construct(
		public readonly SharedWithMeRows $rows,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
