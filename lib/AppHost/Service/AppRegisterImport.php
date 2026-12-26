<?php

/**
 * Handing one app's register document to OpenRegister's import port.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;

/**
 * Reads an app's register document and imports it through the Kernel import port.
 *
 * The port, AppConfigurationImportInterface, is bound to the same
 * ConfigurationService; it is looked up per call so a disabled OpenRegister
 * is only touched when an import is actually attempted.
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
 */
class AppRegisterImport {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  Resolves the import port.
	 * @param IAppManager        $appManager Locates the app's install directory.
	 * @param string             $appId      The app the document belongs to.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly string $appId,
	) {
	}//end __construct()

	/**
	 * Read the app's register document and its `register.d/` fragments.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string} `[$data, $version]`; `$data` is
	 *                                                        `null` when no register JSON was found.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	public function document(): array {
		return (new RegisterDocumentLoader(appManager: $this->appManager))->load(appId: $this->appId);
	}//end document()

	/**
	 * Import one register document.
	 *
	 * @param array<string, mixed> $data    The decoded register document.
	 * @param string               $version The version the document is imported for.
	 * @param boolean              $force   Import even when already configured.
	 *
	 * @return array<string, mixed> The port's result; empty when nothing was imported.
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.1
	 */
	public function run(array $data, string $version, bool $force): array {
		$port = $this->container->get('OCA\OpenRegister\Kernel\Contracts\Core\AppConfigurationImportInterface');
		return (array) $port->importApp(import: new AppImport(appId: $this->appId, data: $data, version: $version, force: $force));
	}//end run()
}//end class
