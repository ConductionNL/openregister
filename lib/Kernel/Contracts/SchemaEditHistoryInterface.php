<?php

/**
 * SchemaEditHistoryInterface: the recorded edits of one schema, newest first.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Lets any area read who edited a schema, when, and which paths, without naming the trail's Db classes.
 */
interface SchemaEditHistoryInterface {

	/**
	 * The schema's most recent edits, newest first, as plain values.
	 *
	 * Each edit holds the actor's uid (`user`) and display name (`userName`),
	 * the moment as an ATOM string (`at`, empty when unknown), the cause of the
	 * write (`cause`, empty when none was recorded) and the dotted paths it
	 * touched (`paths`, for example `properties.level.title`).
	 *
	 * @param int $schemaId The schema's id.
	 * @param int $limit    The most edits to return.
	 *
	 * @return list<array{user: string, userName: string, at: string, cause: string, paths: list<string>}> The edits.
	 *
	 * @throws \OCP\DB\Exception When the trail cannot be read.
	 *
	 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
	 */
	public function recentEdits(int $schemaId, int $limit): array;
}//end interface
