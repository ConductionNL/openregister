<?php

/**
 * The target root of one document store move run, whether it keeps earlier versions, and the run's switches.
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

use OCP\Files\Folder;

/**
 * Where a run moves the registers to and with which switches.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentMoveTarget {

	/**
	 * Constructor.
	 *
	 * @param Folder                   $root          The target root.
	 * @param bool                     $keepsVersions Whether the target keeps earlier versions.
	 * @param DocumentStoreMoveOptions $options       The run's switches.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A measured property of the target, carried as a value.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly Folder $root,
		public readonly bool $keepsVersions,
		public readonly DocumentStoreMoveOptions $options,
	) {
	}//end __construct()
}//end class
