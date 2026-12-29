<?php

/**
 * The retention sources a register's magic tables make.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use Psr\Log\LoggerInterface;

/**
 * Describes the magic tables of a register as retention sources.
 */
class RetentionMagicSources {

	/**
	 * The magic tables' own id column. Magic tables prefix every metadata
	 * column with an underscore, and `MagicMapper` keeps that prefix private.
	 *
	 * @var string
	 */
	private const MAGIC_ID_COLUMN = '_id';

	/**
	 * The magic tables' own retention column.
	 *
	 * @var string
	 */
	private const MAGIC_RETENTION_COLUMN = '_retention';

	/**
	 * @param RegisterMapperInterface $registers Lists the registers.
	 * @param SchemaMapperInterface $schemas Finds a schema by id.
	 * @param ObjectTablesInterface $tables  Resolves the table of a register and schema.
	 * @param LoggerInterface       $logger  Logs a skipped pair.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly ObjectTablesInterface $tables,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve one source per (register, schema) pair that has a magic table.
	 *
	 * A pair whose table has not been materialised is SKIPPED, not thrown on: a
	 * schema with no rows yet is an ordinary state, and one unmaterialised pair
	 * must not take down the sweep for every other pair in the install.
	 *
	 * @return array<int, array<string, mixed>> Source descriptors, possibly empty.
	 */
	public function all(): array {
		$sources   = [];
		$registers = $this->registers();
		$this->preloadSchemasOf(registers: $registers);

		foreach ($registers as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			// The first pair naming a table is the one scanned.
			foreach ($this->ofRegister(register: $register) as $source) {
				$sources[$source['table']] ??= $source;
			}
		}

		return array_values($sources);
	}//end all()

	/**
	 * Read every schema the registers name in one go, for magicTableSource() to find.
	 *
	 * A failing bulk read leaves each schema to its own find(), as before the
	 * preload: one unreadable schema skips its pair, it does not fail the whole scan.
	 *
	 * @param array<int, mixed> $registers The registers.
	 *
	 * @return void
	 */
	private function preloadSchemasOf(array $registers): void {
		try {
			$this->schemas->preloadFiltered(ids: self::schemaIdsOf(registers: $registers));
		} catch (Exception $e) {
			$this->logger->debug(
				'[RetentionRowScanner] Schema bulk read failed, reading each schema on its own: ' . $e->getMessage(),
				['app' => 'openregister']
			);
		}
	}//end preloadSchemasOf()

	/**
	 * The schema ids the registers name, each once.
	 *
	 * @param array<int, mixed> $registers The registers.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-reading-many-schemas-by-id-loads-them-in-one-query
	 */
	private static function schemaIdsOf(array $registers): array {
		$ids = [];
		foreach ($registers as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			$ids += self::numericSchemaIds(register: $register);
		}

		return array_values($ids);
	}//end schemaIdsOf()

	/**
	 * The numeric schema ids of one register, keyed by themselves; none when its schemas cannot be read.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, int> The ids.
	 */
	private static function numericSchemaIds(Register $register): array {
		try {
			$schemaIds = $register->getSchemas();
		} catch (\Throwable) {
			// The walk below meets this register and handles it as before; the preload only skips it.
			return [];
		}

		$ids = [];
		foreach ($schemaIds as $schemaId) {
			if (is_numeric($schemaId) === true) {
				$ids[(int)$schemaId] = (int)$schemaId;
			}
		}

		return $ids;
	}//end numericSchemaIds()

	/**
	 * Every register, unscoped; none when they cannot be enumerated.
	 *
	 * @return array<int, mixed> The registers.
	 */
	private function registers(): array {
		try {
			return $this->registers->findAll(_multitenancy: false);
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
	public function ofRegister(Register $register): array {
		$sources = [];
		foreach ($register->getSchemas() as $schemaId) {
			$source = $this->magicTableSource(register: $register, schemaId: $schemaId);
			if ($source !== null) {
				$sources[] = $source;
			}
		}

		return $sources;
	}//end ofRegister()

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
			$schema = $this->schemas->find((int)$schemaId);

			if ($this->tables->existsTableForRegisterSchema(register: $register, schema: $schema) === false) {
				return null;
			}

			$table = $this->tables->getTableNameForRegisterSchema(register: $register, schema: $schema);
		} catch (Exception $e) {
			$this->skipPair(register: (string)$register->getId(), schema: $schemaId, error: $e);
			return null;
		}

		return $this->magicDescriptor(table: $table, pair: new RegisterSchema(register: $register, schema: $schema));
	}//end magicTableSource()

	/**
	 * Say that one (register, schema) pair is left out of the scan.
	 *
	 * @param string     $register The register id that was skipped.
	 * @param string|int $schema   The schema id that was skipped.
	 * @param Exception  $error    Why.
	 *
	 * @return void
	 */
	private function skipPair(string $register, string|int $schema, Exception $error): void {
		$this->logger->warning(
			sprintf(
				'[RetentionRowScanner] Skipping register #%s schema #%s in the retention scan: %s',
				$register,
				(string)$schema,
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
