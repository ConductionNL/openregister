<?php

/**
 * OpenRegister register schema unlinker
 *
 * Takes a removed schema out of the registers that list it, for the prune-retired-schemas command.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaCatalogInterface;

/**
 * Finds the registers that list a schema and drops the schema from each of them.
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
 */
final class RegisterSchemaUnlinker {

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface $catalog Reads and updates the registers.
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
	) {
	}//end __construct()

	/**
	 * Drop one schema id from a register's stored schema list.
	 *
	 * The stored list holds ids as ints or as strings depending on which import
	 * era wrote it, so `"74"` and `74` are the same reference and both have to
	 * go. A strict comparison here would leave the string form behind and the
	 * register would keep pointing at a row that no longer exists.
	 *
	 * Entries that are not numeric at all are preserved untouched: they are not
	 * this id, and silently dropping them would corrupt the register.
	 *
	 * @param array<int, mixed> $schemaRefs The register's stored schema list.
	 * @param int $schemaId The schema id to remove.
	 *
	 * @return array<int, mixed> The list with every form of that id removed.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public static function unlinkSchemaId(array $schemaRefs, int $schemaId): array {
		return array_values(
			array_filter(
				$schemaRefs,
				static fn ($ref): bool => self::refersToSchemaId(ref: $ref, schemaId: $schemaId) === false
			)
		);
	}//end unlinkSchemaId()

	/**
	 * Whether one entry of a register's schema list is the given id, as an
	 * integer or a numeric string. Anything else never matches.
	 *
	 * @param mixed $ref      One entry of the register's schema list.
	 * @param int   $schemaId The id to match.
	 *
	 * @return bool True when the entry names the id.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	private static function refersToSchemaId(mixed $ref, int $schemaId): bool {
		if (is_int($ref) === false && is_string($ref) === false) {
			return false;
		}

		if (is_string($ref) === true && is_numeric($ref) === false) {
			return false;
		}

		return ((int)$ref === $schemaId);
	}//end refersToSchemaId()

	/**
	 * Take a removed schema out of every register that lists it.
	 *
	 * Runs after the teardown, so a refused teardown leaves the registers as they were.
	 * The registers are read here, not before the teardown, so a slow teardown cannot
	 * write back a stale list. A failed update is reported per register: the schema is
	 * gone by then, and a rerun would no longer find it. A failed update is
	 * counted, so the command exits non-zero.
	 *
	 * @param int                     $schemaId The removed schema's id.
	 * @param PruneRetiredSchemasPass $pass     The run's tally and the console output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function unlinkFromRegisters(int $schemaId, PruneRetiredSchemasPass $pass): void {
		foreach ($this->registersReferencing(schemaId: $schemaId) as $register) {
			$this->unlinkFromRegister(register: $register, schemaId: $schemaId, pass: $pass);
		}
	}//end unlinkFromRegisters()

	/**
	 * Take the removed schema out of one register's list and save it; a failed update is counted and reported.
	 *
	 * @param Register                $register The register that lists the schema.
	 * @param int                     $schemaId The removed schema's id.
	 * @param PruneRetiredSchemasPass $pass     The run's tally and the console output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	private function unlinkFromRegister(Register $register, int $schemaId, PruneRetiredSchemasPass $pass): void {
		$output = $pass->output;
		$label  = sprintf('register id=%d (%s)', (int)$register->getId(), (string)$register->getSlug());
		$register->setSchemas(self::unlinkSchemaId(schemaRefs: $register->getSchemas(), schemaId: $schemaId));

		try {
			$this->catalog->registers()->update($register);
			$output->writeln(sprintf('  <info>unlinked from %s</info>', $label));
		} catch (\Throwable $e) {
			$pass->run->notUnlinked++;
			$output->writeln(
				sprintf('  <error>NOT UNLINKED: %s still lists removed schema %d: %s</error>', $label, $schemaId, $e->getMessage())
			);
		}
	}//end unlinkFromRegister()

	/**
	 * Every register whose schema list references this schema id.
	 *
	 * @param int $schemaId The schema id to look for.
	 *
	 * @return Register[] The referencing registers.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function registersReferencing(int $schemaId): array {
		$matches = [];

		foreach ($this->catalog->registers()->findAll(_multitenancy: false) as $register) {
			foreach ($register->getSchemas() as $ref) {
				if ((int)$ref === $schemaId) {
					$matches[] = $register;
					break;
				}
			}
		}

		return $matches;
	}//end registersReferencing()
}//end class
