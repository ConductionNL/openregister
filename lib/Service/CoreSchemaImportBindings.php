<?php

/**
 * Interface => service map of the schema import services in the Core area.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The schema import part of CoreServiceBindings::BINDINGS, which spreads it in.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class CoreSchemaImportBindings {

	/**
	 * The schema import interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface::class
			=> \OCA\OpenRegister\Service\SchemaImport\SchemaImportService::class,
		\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport::class
			=> \OCA\OpenRegister\Service\SchemaImport\Fetch\NextcloudSchemaFetchTransport::class,
		\OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceSource::class
			=> \OCA\OpenRegister\Service\SchemaImport\Ref\FetchedReferenceSource::class,
		\OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup::class
			=> \OCA\OpenRegister\Service\SchemaImport\Ref\SchemaBoundLookup::class,
	];
}//end class
