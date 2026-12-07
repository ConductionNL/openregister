<?php

/**
 * An in-memory RunRecordsInterface for the import and instance set tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;

/**
 * Keeps the records in an array; `saves` counts every save.
 */
final class InMemoryRunRecords implements RunRecordsInterface {

	/** @var array<int, array<string, mixed>> */
	public array $records = [];

	public int $saves = 0;

	public function open(array $fields): array {
		$id = count($this->records) + 1;
		$this->records[$id] = $fields + ['id' => $id, 'uuid' => 'job-'.$id, 'total' => 0, 'report' => null];
		return $this->records[$id];
	}

	public function save(int $id, array $fields): array {
		$this->saves++;
		$this->records[$id] = $fields + $this->records[$id];
		return $this->records[$id];
	}

	public function find(int $id): ?array {
		return $this->records[$id] ?? null;
	}

	public function readState(int $id): ?string {
		return $this->records[$id]['state'] ?? null;
	}
}
