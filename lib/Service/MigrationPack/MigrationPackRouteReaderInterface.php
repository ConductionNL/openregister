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

use DateTimeImmutable;
use OCP\IRequest;

/**
 * Reads the pack id and the expected update time from a migration pack request.
 *
 * One role of MigrationPackRequestReaderInterface: a caller that needs only this role types against it.
 */
interface MigrationPackRouteReaderInterface {
	/**
	 * The pack row id from the route, falling back to the dispatched argument.
	 *
	 * The dispatched `$id` is read from the merged parameters, where a body
	 * `id` wins; a pack slug there is cast to 0. The route value does not
	 * have that problem.
	 *
	 * @param IRequest $request      The request.
	 * @param int      $dispatchedId The id the dispatcher passed to the controller.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	public function routeId(IRequest $request, int $dispatchedId): int;

	/**
	 * The `updatedAt` an update was based on, from the envelope's `expectedUpdatedAt`.
	 *
	 * An update that names it is refused when the pack was saved since; one
	 * that does not overwrites whatever is stored. Only the envelope carries
	 * it: in the raw form every body key belongs to the pack document.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return DateTimeImmutable|null Null when the request names no version.
	 *
	 * @throws \OCA\OpenRegister\Exception\MigrationPackRequestException When it is not a date-time as the API answers `updatedAt`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	public function expectedUpdatedAt(IRequest $request): ?DateTimeImmutable;
}//end interface
