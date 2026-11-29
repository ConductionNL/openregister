<?php
/**
 * ProcessingCatalogueSeederInterface: writes the processing activities a configuration declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/processing-catalogue-seeded-on-import/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Writes the processing activities a configuration declares to the record of
 * processing, as drafts (Compliance).
 *
 * The configuration import (Configuration) calls it once per import, so the
 * import never names the Compliance seeder itself.
 */
interface ProcessingCatalogueSeederInterface {

	/**
	 * Write every activity the configuration declares that the record does not hold yet.
	 *
	 * @param array<string, mixed> $data The configuration being imported.
	 *
	 * @return array{created: list<string>, kept: list<string>, failed: array<string, string>}
	 *
	 * @spec openspec/changes/processing-catalogue-seeded-on-import/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
	 */
	public function seed(array $data): array;
}//end interface
