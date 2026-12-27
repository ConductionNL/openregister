<?php

/**
 * ImportRowFrame: a run and the provenance of the row being decided.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * The run and the migration record's provenance, if the row is one, passed as one.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportRowFrame {

	/**
	 * Constructor.
	 *
	 * @param ImportRun       $run        The preview, its destination and saved mapping, if any.
	 * @param Provenance|null $provenance The migration record's provenance, if the row is one.
	 */
	public function __construct(
		public readonly ImportRun $run,
		public readonly ?Provenance $provenance=null,
	) {
	}//end __construct()
}//end class
