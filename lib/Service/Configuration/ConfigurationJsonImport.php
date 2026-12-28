<?php

/**
 * ConfigurationJsonImport: one configuration array to import, the configuration it is tracked on and how to import it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;

/**
 * The configuration data, the Configuration entity it is tracked on, its owner, app and version, and whether to force it.
 *
 * The typed form of the six parameters of ConfigurationService::importFromJson().
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ConfigurationJsonImport {

	/**
	 * Constructor.
	 *
	 * @param array              $data          The configuration JSON content.
	 * @param Configuration|null $configuration The configuration entity the import is tracked on; an import without one is refused.
	 * @param string|null        $owner         The owner of the imported entities.
	 * @param string|null        $appId         The app ID for version tracking, read from the data when null.
	 * @param string|null        $version       The version for version tracking, read from the data when null.
	 * @param bool               $force         Import even if the same or a newer version already exists.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Force flag to override version checks
	 */
	public function __construct(
		public readonly array $data,
		public readonly ?Configuration $configuration=null,
		public readonly ?string $owner=null,
		public readonly ?string $appId=null,
		public readonly ?string $version=null,
		public readonly bool $force=false,
	) {
	}//end __construct()
}//end class
