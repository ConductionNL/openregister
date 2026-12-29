<?php

/**
 * How the dashboard lists a register's schemas.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Search\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Db\Schema;

/**
 * Which schemas a register entry lists, and whether each is only its id and statistics.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */
final class DashboardListing {
	/**
	 * Constructor.
	 *
	 * @param int|null $schemaId  Restrict to one schema, or null for all.
	 * @param bool     $statsOnly Whether a schema entry is only its id and statistics (`_schemas=stats`).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the request's `_schemas=stats`, passed through.
	 */
	public function __construct(
		public readonly ?int $schemaId = null,
		public readonly bool $statsOnly = false,
	) {
	}//end __construct()

	/**
	 * Whether a schema is listed.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
	 */
	public function includes(Schema $schema): bool {
		return $this->schemaId === null || $schema->getId() === $this->schemaId;
	}//end includes()

	/**
	 * One schema's entry: its id and statistics, or the whole schema with its statistics.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $stats  The schema's statistics within its register.
	 *
	 * @return array<string, mixed> The schema entry, with `stats`.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
	 */
	public function entry(Schema $schema, array $stats): array {
		if ($this->statsOnly === true) {
			return ['id' => $schema->getId(), 'stats' => $stats];
		}

		$entry          = $schema->jsonSerialize();
		$entry['stats'] = $stats;

		return $entry;
	}//end entry()
}//end class
