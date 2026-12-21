<?php

/**
 * MagicMapper pair entities
 *
 * The registers and schemas behind the register/schema pairs the statistics count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use Psr\Log\LoggerInterface;

/**
 * Request-scoped register and schema reads for MagicStatisticsHandler.
 *
 * Split from MagicStatisticsHandler, which builds it in its constructor; the
 * reads, their order and their caching are unchanged.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 */
class MagicPairEntities {

	/**
	 * Registers already fetched this request, keyed by id.
	 *
	 * @var array<int, Register>
	 */
	private array $registers = [];

	/**
	 * Schemas already fetched this request, keyed by id.
	 *
	 * @var array<int, Schema>
	 */
	private array $schemas = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface $catalog The register and schema mappers.
	 * @param LoggerInterface        $logger  Logs a failed bulk schema read.
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read the registers and schemas of many pairs in bulk before they are counted one by one.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The pairs.
	 *
	 * @return void
	 */
	public function preload(array $pairs): void {
		$this->preloadRegisters(pairs: $pairs);
		$this->preloadSchemas(pairs: $pairs);
	}//end preload()

	/**
	 * One pair's register and schema through the request cache, or null when either cannot be read.
	 *
	 * @param array{0: int, 1: int} $ids The register id and the schema id.
	 *
	 * @return RegisterSchema|null
	 */
	public function pairTable(array $ids): ?RegisterSchema {
		try {
			return new RegisterSchema(register: $this->findRegisterCached(registerId: $ids[0]), schema: $this->findSchemaCached(schemaId: $ids[1]));
		} catch (Exception $e) {
			return null;
		}
	}//end pairTable()

	/**
	 * Find a Register, reusing the entity within this request.
	 *
	 * Statistics walk every register/schema pair, and a caller that wants stats for N
	 * registers calls getStatistics() N times — so the SAME register and schema rows were
	 * re-fetched from the database over and over. On a dev instance with 76 registers and
	 * 1,231 schemas that was ~2,500 redundant SELECTs to render one list.
	 *
	 * Registers and schemas do not change mid-request, so hold on to them.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return Register The register entity.
	 *
	 * @spec exclude request-scoped identity cache; no behaviour change
	 */
	public function findRegisterCached(int $registerId): Register {
		if (isset($this->registers[$registerId]) === false) {
			$this->registers[$registerId] = $this->catalog->registers()->find(
				$registerId,
				_multitenancy: false,
				_rbac: false
			);
		}

		return $this->registers[$registerId];
	}//end findRegisterCached()

	/**
	 * Load the registers of the given pairs that are not cached yet, in one query.
	 *
	 * Before, findRegisterCached() read them one by one (one query per register
	 * of a pair walk). The rows are those find() returns with RBAC and multi-tenancy
	 * off; a register the bulk read misses is still read on its own later.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function preloadRegisters(array $pairs): void {
		$missing = $this->uncachedRegisterIds(pairs: $pairs);
		if (count($missing) < 2) {
			return;
		}

		try {
			foreach ($this->catalog->registers()->findMultipleOptimized(array_values($missing)) as $id => $register) {
				$this->registers[(int) $id] = $register;
			}
		} catch (Exception $e) {
			// Each register is then read on its own, as before.
			return;
		}
	}//end preloadRegisters()

	/**
	 * The register ids of the pairs that are not in the request cache yet.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return array<int, int> The ids, keyed by themselves.
	 */
	private function uncachedRegisterIds(array $pairs): array {
		$missing = [];
		foreach ($pairs as $pair) {
			$registerId = (int) $pair['registerId'];
			if (isset($this->registers[$registerId]) === false) {
				$missing[$registerId] = $registerId;
			}
		}

		return $missing;
	}//end uncachedRegisterIds()

	/**
	 * Read the schemas of the given pairs in one query.
	 *
	 * A walk over every pair otherwise reads each schema on its own (43 single
	 * reads on the bundled registers, ~12 ms of GET /api/dashboard). A schema the
	 * bulk read misses is read on its own, and a failed bulk read leaves every
	 * schema to its own read.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register-schema pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function preloadSchemas(array $pairs): void {
		try {
			$this->catalog->schemas()->preloadUnfiltered(ids: array_values(array_unique(array_map('intval', array_column($pairs, 'schemaId')))));
		} catch (Exception $e) {
			$this->logger->debug(message: '[MagicStatisticsHandler] Schema bulk read failed: '.$e->getMessage());
		}
	}//end preloadSchemas()

	/**
	 * Find a Schema, reusing the entity within this request.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return Schema The schema entity.
	 *
	 * @see self::findRegisterCached() for why this cache exists.
	 *
	 * @spec exclude request-scoped identity cache; no behaviour change
	 */
	public function findSchemaCached(int $schemaId): Schema {
		if (isset($this->schemas[$schemaId]) === false) {
			$this->schemas[$schemaId] = $this->catalog->schemas()->find(
				$schemaId,
				_multitenancy: false,
				_rbac: false
			);
		}

		return $this->schemas[$schemaId];
	}//end findSchemaCached()
}//end class
