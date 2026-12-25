<?php

/**
 * AppConfigurationImportInterface: where a caller outside Core imports an app's bundled configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;

/**
 * Imports the configuration an app ships, from its decoded JSON data.
 *
 * Core's configuration import answers it (its own importer interface extends this one), so
 * a register-descriptor repair step outside Core imports without naming the Core service.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
interface AppConfigurationImportInterface {

	/**
	 * Import the configuration an app ships, version-checked unless the import says it is forced.
	 *
	 * @param AppImport $import The app, its decoded configuration, its version and whether it is forced.
	 *
	 * @return array The import results (registers, schemas, objects, ...).
	 *
	 * @throws \Exception If the import fails.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function importApp(AppImport $import): array;

	/**
	 * Import configuration from an app's JSON data, with version checking unless forced.
	 *
	 * @param string               $appId   The application ID (e.g. 'opencatalogi').
	 * @param array<string, mixed> $data    The configuration data to import.
	 * @param string               $version The version of the configuration.
	 * @param bool                 $force   Whether to import regardless of the version check.
	 *
	 * @return array The import results (registers, schemas, objects, ...).
	 *
	 * @throws \Exception If the import fails.
	 *
	 * @deprecated Use importApp(new AppImport(...)); the force flag goes once no app passes it.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function importFromApp(string $appId, array $data, string $version, bool $force = false): array;
}//end interface
