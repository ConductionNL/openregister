<?php

/**
 * What the migration-pack endpoints read from a request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\MigrationPack
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\MigrationPack;

/**
 * What the migration-pack endpoints read from a request.
 *
 * Bound to MigrationPackRequestReader in ContractBindings. Every method is described on MigrationPackRequestReader.
 * The preview bounds live here so callers name only the interface.
 *
 * It is the union of MigrationPackRouteReaderInterface (the pack id and the expected update time of a request)
 * and MigrationPackDefinitionReaderInterface (the posted or uploaded definition and the preview input); the
 * preview limits stay here.
 */
interface MigrationPackRequestReaderInterface extends MigrationPackRouteReaderInterface, MigrationPackDefinitionReaderInterface {
	/**
	 * The most sample rows one preview request may map.
	 *
	 * @var int
	 */
	public const MAX_PREVIEW_ROWS = 20;

	/**
	 * The largest preview input, definition and rows together, as JSON bytes.
	 *
	 * The row count alone does not bound the work: one row can carry any
	 * number of columns, and every row runs through the mapping engine in the
	 * request. 1 MiB holds a large pack with long lookup tables and twenty
	 * wide rows.
	 *
	 * @var int
	 */
	public const MAX_PREVIEW_BYTES = 1048576;
}//end interface
