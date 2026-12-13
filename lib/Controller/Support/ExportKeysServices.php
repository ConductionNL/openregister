<?php

/**
 * OpenRegister ExportKeysController services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Exchange\ExportKeyDirectory;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use Psr\Log\LoggerInterface;

/**
 * The key collaborators of ExportKeysController, wired by DI autowiring.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */
final class ExportKeysServices {
	/**
	 * Bundle the services.
	 *
	 * @param ExportKeyService   $exportKeys Creates, rotates and deletes keys.
	 * @param ExportKeyDirectory $directory  Lists keys without reading them.
	 * @param LoggerInterface    $logger     Records an unexpected failure, never a key.
	 */
	public function __construct(
		public readonly ExportKeyService $exportKeys,
		public readonly ExportKeyDirectory $directory,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
