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
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use Psr\Log\LoggerInterface;

/**
 * Describes the magic tables of a register as retention sources.
 */
class RetentionMagicSources {

	private const MAGIC_ID_COLUMN = '_id';

	private const MAGIC_RETENTION_COLUMN = '_retention';

	/**
	 * @param SchemaMapperInterface $schemas Finds a schema by id.
	 * @param ObjectTablesInterface $tables  Resolves the table of a register and schema.
	 * @param LoggerInterface       $logger  Logs a skipped pair.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ObjectTablesInterface $tables,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
