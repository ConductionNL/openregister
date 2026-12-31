<?php

/**
 * Measures how much of a register an authorization grant reaches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use Throwable;

/**
 * The share is measured in the register's objects (decision 5.2, 5 Dec 2026).
 *
 * A grant on a register reaches all its objects. A grant on a schema reaches
 * every object of that schema, a conditional rule counted whole (an upper
 * bound); for a schema in several registers the largest share counts. An
 * empty register is reached by nothing.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class GrantShare {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface      $registers Finds a register's schemas and a schema's registers.
	 * @param MagicTableRowReaderInterface $objects   Counts the objects of a register and schema.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly MagicTableRowReaderInterface $objects,
	) {
	}//end __construct()

	/**
	 * The share, in per cent, of a register a grant on it reaches.
	 *
	 * @param Register $register The register.
	 *
	 * @return float 100 when it holds objects, 0 when it is empty.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function ofRegister(Register $register): float {
		$total = array_sum($this->countsOf(register: $register));
		if ($total === 0) {
			return 0.0;
		}

		return 100.0;
	}//end ofRegister()

	/**
	 * The largest share, in per cent, of any register holding the schema that a grant on the schema reaches.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return float The share, 0 when no register holding it has objects.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function ofSchema(Schema $schema): float {
		$largest = 0.0;
		foreach ($this->registers->getAllRegisterIdsWithSchema(schemaId: (int) $schema->getId()) as $registerId) {
			$largest = max($largest, $this->shareInRegister(registerId: (int) $registerId, schemaId: (int) $schema->getId()));
		}

		return $largest;
	}//end ofSchema()

	/**
	 * The share, in per cent, of one register's objects that sit in the schema.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return float The share, 0 when the register is gone or holds no objects.
	 */
	private function shareInRegister(int $registerId, int $schemaId): float {
		try {
			$register = $this->registers->find(id: $registerId, _rbac: false, _multitenancy: false);
		} catch (Throwable $missing) {
			return 0.0;
		}

		$counts = $this->countsOf(register: $register);
		$total  = array_sum($counts);
		if ($total === 0) {
			return 0.0;
		}

		return (100.0 * (float) ($counts[$schemaId] ?? 0)) / (float) $total;
	}//end shareInRegister()

	/**
	 * The object count of each schema of a register, by schema id.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, int> The counts.
	 */
	private function countsOf(Register $register): array {
		$counts = [];
		foreach ($this->registers->getSchemasOfRegister(register: $register, _rbac: false) as $schema) {
			$counts[(int) $schema->getId()] = $this->objects->countObjectsInRegisterSchemaTable(
				query: [],
				register: $register,
				schema: $schema
			);
		}

		return $counts;
	}//end countsOf()
}//end class
