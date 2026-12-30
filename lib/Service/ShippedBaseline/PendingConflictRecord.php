<?php

/**
 * A schema's pending conflicts record, named by the schema's slug.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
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
 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

/**
 * The slug of a schema and the conflicts record the last guarded import left for it.
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
 */
final class PendingConflictRecord {

	/**
	 * Constructor.
	 *
	 * @param string               $slug   The schema slug.
	 * @param array<string, mixed> $record The pending conflicts record, empty when none was recorded.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly array $record,
	) {
	}//end __construct()

	/**
	 * The record again with only the given conflicts, from the same app and app version.
	 *
	 * @param array<int, array<string, mixed>> $remaining The conflicts that stay pending.
	 *
	 * @return ShippedDefinition The record to store.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
	 */
	public function keeping(array $remaining): ShippedDefinition {
		return new ShippedDefinition(
			definition: ['conflicts' => $remaining],
			app: (string)($this->record['app'] ?? ''),
			appVersion: (string)($this->record['appVersion'] ?? '')
		);
	}//end keeping()
}//end class
