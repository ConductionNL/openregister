<?php

/**
 * OpenRegister Schema Import — SourceCheckInputs.
 *
 * Where the nightly check finds the imported schemas and their providers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDiffInterface;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;

/**
 * The schema mapper (read and the quiet save of lastCheck) and the provider store.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class SourceCheckInputs {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas   The schema mapper.
	 * @param SchemaProviderStore   $providers The provider store.
	 * @param SchemaDiffInterface   $diff      Classifies a proposed schema against the current one (Core port).
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemas,
		public readonly SchemaProviderStore $providers,
		public readonly SchemaDiffInterface $diff,
	) {
	}//end __construct()

}//end class
