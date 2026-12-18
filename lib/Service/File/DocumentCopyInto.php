<?php

/**
 * Where a copy goes: the parent folder on the target, in one register's copy run.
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
 * The parent folder a node is copied into, with the run that records the copy.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentCopyInto {

	/**
	 * Constructor.
	 *
	 * @param Folder          $parent Where the copy goes.
	 * @param DocumentCopyRun $run    The register's run.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly Folder $parent,
		public readonly DocumentCopyRun $run,
	) {
	}//end __construct()

	/**
	 * The same run, one folder deeper.
	 *
	 * @param Folder $parent The folder the children's copies go into.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function in(Folder $parent): self {
		return new self(parent: $parent, run: $this->run);
	}//end in()
}//end class
