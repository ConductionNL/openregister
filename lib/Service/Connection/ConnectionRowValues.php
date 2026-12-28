<?php

/**
 * Reads the values of connection, synchronization and run rows for the connection health report.
 *
 * A connection's display name, a synchronization's name, a row's id and a run's
 * time, read the same way by every part of the report.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

/**
 * The values a connection health report reads from its rows.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
class ConnectionRowValues {
	/**
	 * A synchronization's name, else its id.
	 *
	 * @param string                                             $syncId The synchronization id.
	 * @param array<string, array{name: string, source: string}> $names  The names.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function synchronizationName(string $syncId, array $names): string {
		$name = ($names[$syncId]['name'] ?? '');
		if ($name === '') {
			return $syncId;
		}

		return $name;
	}//end synchronizationName()

	/**
	 * A connection's display name.
	 *
	 * @param array<string, mixed> $connection The connection row.
	 *
	 * @return string The title, else its key.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function connectionName(array $connection): string {
		$title = trim((string)($connection['title'] ?? ''));
		if ($title !== '') {
			return $title;
		}

		return (string)($connection['key'] ?? '');
	}//end connectionName()

	/**
	 * A row's id: `id`, else `@self.id`, else `uuid`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? $row['uuid'] ?? '');
	}//end idOf()

	/**
	 * A time value as Unix time.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The time, or null when empty or unreadable.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function time(mixed $value): ?int {
		$text = trim((string)$value);
		if ($text === '') {
			return null;
		}

		$time = strtotime($text);
		if ($time === false) {
			return null;
		}

		return $time;
	}//end time()
}//end class
