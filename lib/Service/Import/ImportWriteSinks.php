<?php

/**
 * ImportWriteSinks: where a committed import writes its rows and remembers them.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The object write path and the provenance ledger of a commit, passed as one.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportWriteSinks {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objects    The object write path.
	 * @param ImportProvenanceLedger|null $provenance Remembers where a written row came from.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly ?ImportProvenanceLedger $provenance=null,
	) {
	}//end __construct()
}//end class
