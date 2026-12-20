<?php

/**
 * RetentionMagicSources — one scan source per (register, schema) pair whose
 * magic table exists, for the retention row scan.
 *
 * Split out of {@see RetentionRowScanner}, which keeps the legacy source, the
 * "holds a retention row" probe and the paging. Log lines keep the
 * `[RetentionRowScanner]` prefix so an operator's grep still finds them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * The magic-table sources of the retention scan.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
 */
final class RetentionMagicSources {

	/**
	 * The magic tables' own id column (see {@see RetentionRowScanner}).
	 */
	private const MAGIC_ID_COLUMN = '_id';

	/**
	 * The magic tables' own retention column (see {@see RetentionRowScanner}).
	 */
	private const MAGIC_RETENTION_COLUMN = '_retention';

	/**
	 * Register repository, used to enumerate pairs.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema repository, used to enumerate pairs.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Magic-table resolver.
	 *
	 * @var ObjectTablesInterface
	 */
	private readonly ObjectTablesInterface $objectTables;

	/**
	 * Constructor.
	 *
	 * @param RetentionScanStores $stores The repositories the scan walks.
	 * @param LoggerInterface     $logger Logger for skipped pairs.
	 *
	 * @return void
	 */
	public function __construct(
		RetentionScanStores $stores,
		private readonly LoggerInterface $logger,
	) {
		$this->registerMapper = $stores->catalog->registers();
		$this->schemaMapper = $stores->catalog->schemas();
		$this->objectTables = $stores->catalog->tables();
	}//end __construct()

	/**
	 * Resolve one source per (register, schema) pair that has a magic table.
	 *
	 * A pair whose table has not been materialised is SKIPPED, not thrown on: a
	 * schema with no rows yet is an ordinary state, and one unmaterialised pair
	 * must not take down the sweep for every other pair in the install.
	 *
	 * @return array<int, array<string, mixed>> Source descriptors, possibly empty.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 */
	public function sources(): array {
		$sources   = [];
		$registers = $this->registers();
		// One read for every schema magicTableSource() finds below. A failing bulk
		// read leaves each schema to its own find(), as before the preload: one
		// unreadable schema skips its pair, it does not fail the whole scan.
		try {
			$this->schemaMapper->preloadFiltered(ids: $this->schemaIdsOf(registers: $registers));
		} catch (Exception $e) {
			$this->logger->debug(
				'[RetentionRowScanner] Schema bulk read failed, reading each schema on its own: ' . $e->getMessage(),
				['app' => 'openregister']
			);
		}

		foreach ($registers as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			// The first pair naming a table is the one scanned.
			foreach ($this->sourcesOfRegister(register: $register) as $source) {
				$sources[$source['table']] ??= $source;
			}
		}

		return array_values($sources);
	}//end sources()

	/**
	 * The schema ids the registers name, each once.
	 *
	 * @param array<int, mixed> $registers The registers.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	private function schemaIdsOf(array $registers): array {
		$ids = [];
		foreach ($registers as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			try {
				$schemaIds = $register->getSchemas();
			} catch (\Throwable) {
				// The walk below meets this register and handles it as before; the preload only skips it.
				continue;
			}

			foreach ($schemaIds as $schemaId) {
				if (is_numeric($schemaId) === true) {
					$ids[(int)$schemaId] = (int)$schemaId;
				}
			}
		}

		return array_values($ids);
	}//end schemaIdsOf()

	/**
	 * Every register, unscoped; none when they cannot be enumerated.
	 *
	 * @return array<int, mixed> The registers.
	 */
	private function registers(): array {
		try {
			return $this->registerMapper->findAll(_multitenancy: false);
		} catch (Exception $e) {
			$this->logger->warning(
				'[RetentionRowScanner] Could not enumerate registers for the retention scan: ' . $e->getMessage(),
				['app' => 'openregister', 'exception' => $e]
			);
			return [];
		}
	}//end registers()

	/**
	 * The magic-table sources of one register's schemas, in the register's order.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, array<string, mixed>> Source descriptors.
	 */
	private function sourcesOfRegister(Register $register): array {
		$sources = [];
		foreach ($register->getSchemas() as $schemaId) {
			$source = $this->magicTableSource(register: $register, schemaId: $schemaId);
			if ($source !== null) {
				$sources[] = $source;
			}
		}

		return $sources;
	}//end sourcesOfRegister()

	/**
	 * One magic-table source descriptor, or null when the pair has no table.
	 *
	 * @param Register   $register The register the pair belongs to.
	 * @param string|int $schemaId The schema id as the register lists it.
	 *
	 * @return array<string, mixed>|null The descriptor, or null when unusable.
	 */
	private function magicTableSource(Register $register, string|int $schemaId): ?array {
		try {
			$schema = $this->schemaMapper->find((int)$schemaId);

			if ($this->objectTables->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
				return null;
			}

			$table = $this->objectTables->getTableNameForRegisterSchema(register: $register, schema: $schema);
		} catch (Exception $e) {
			$this->skipPair(pair: new RegisterSchemaRef(register: (string)$register->getId(), schema: $schemaId), error: $e);
			return null;
		}

		return $this->magicDescriptor(table: $table, pair: new RegisterSchema(register: $register, schema: $schema));
	}//end magicTableSource()

	/**
	 * Say that one (register, schema) pair is left out of the scan.
	 *
	 * @param RegisterSchemaRef $pair  The register id and the schema id that were skipped.
	 * @param Exception         $error Why.
	 *
	 * @return void
	 */
	private function skipPair(RegisterSchemaRef $pair, Exception $error): void {
		$this->logger->warning(
			sprintf(
				'[RetentionRowScanner] Skipping register #%s schema #%s in the retention scan: %s',
				(string)$pair->register,
				(string)$pair->schema,
				$error->getMessage()
			),
			['app' => 'openregister']
		);
	}//end skipPair()

	/**
	 * A magic table as a source descriptor.
	 *
	 * @param string         $table The magic table.
	 * @param RegisterSchema $pair  The register and schema it holds.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function magicDescriptor(string $table, RegisterSchema $pair): array {
		return [
			'table' => $table,
			'label' => $table,
			'select' => self::MAGIC_ID_COLUMN,
			'idColumn' => self::MAGIC_ID_COLUMN,
			'retentionColumn' => self::MAGIC_RETENTION_COLUMN,
			'legacy' => false,
			'register' => $pair->register,
			'schema' => $pair->schema,
		];
	}//end magicDescriptor()
}//end class
