<?php

/**
 * The registers a document store move walks and what it records about them.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\DocumentMoveMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;

/**
 * The current root, the recorded mapping, the upload guard and the registers, injected into DocumentStoreMove as one bundle.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentStoreMoveRecords {

	/**
	 * Constructor.
	 *
	 * @param DocumentStore           $store     The current root.
	 * @param DocumentMoveMapper      $moves     The recorded mapping, which makes a run resumable.
	 * @param DocumentStoreMoveGuard  $guard     Holds uploads off a moving register.
	 * @param RegisterMapperInterface $registers The registers to move.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly DocumentStore $store,
		public readonly DocumentMoveMapper $moves,
		public readonly DocumentStoreMoveGuard $guard,
		public readonly RegisterMapperInterface $registers,
	) {
	}//end __construct()
}//end class
