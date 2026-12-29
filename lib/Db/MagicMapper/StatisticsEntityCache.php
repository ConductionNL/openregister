<?php

/**
 * The registers and schemas a statistics walk reads, each read once per request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version   GIT: <git_id>
 *
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use Psr\Log\LoggerInterface;

/**
 * Holds the registers and schemas a statistics walk reads, for the request.
 *
 * Statistics walk every register/schema pair, and a caller that wants stats for N
 * registers calls getStatistics() N times, so the same register and schema rows were
 * read from the database over and over. On a dev instance with 76 registers and
 * 1,231 schemas that was ~2,500 redundant SELECTs to render one list. Registers and
 * schemas do not change mid-request, so they are held here.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */
final class StatisticsEntityCache {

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
	 * @param LoggerInterface        $logger  Notes a failed bulk read of schemas.
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read the registers and schemas of the given pairs in bulk, ahead of the walk.
	 *
	 * A register or schema the bulk read misses is still read on its own later,
	 * and a failed bulk read leaves each to its own read.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function preload(array $pairs): void {
		$this->preloadRegisters(pairs: $pairs);
		$this->preloadSchemas(pairs: $pairs);
	}//end preload()

	/**
	 * Find a Register, reusing the entity within this request.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return Register The register entity.
	 *
	 * @spec exclude request-scoped identity cache; no behaviour change
	 */
	public function register(int $registerId): Register {
		if (isset($this->registers[$registerId]) === false) {
			$this->registers[$registerId] = $this->catalog->registers()->find(
				$registerId,
				_multitenancy: false,
				_rbac: false
			);
		}

		return $this->registers[$registerId];
	}//end register()

	/**
	 * Find a Schema, reusing the entity within this request.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return Schema The schema entity.
	 *
	 * @spec exclude request-scoped identity cache; no behaviour change
	 */
	public function schema(int $schemaId): Schema {
		if (isset($this->schemas[$schemaId]) === false) {
			$this->schemas[$schemaId] = $this->catalog->schemas()->find(
				$schemaId,
				_multitenancy: false,
				_rbac: false
			);
		}

		return $this->schemas[$schemaId];
	}//end schema()

	/**
	 * Load the registers of the given pairs that are not held yet, in one query.
	 *
	 * The rows are those find() returns with RBAC and multi-tenancy off. With
	 * fewer than two missing, the single read is as cheap.
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return void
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
	 * The register ids of the pairs that are not held yet.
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
	 * reads on the bundled registers, ~12 ms of GET /api/dashboard).
	 *
	 * @param array<int, array{registerId: int|string, schemaId: int|string}> $pairs The register/schema pairs.
	 *
	 * @return void
	 */
	private function preloadSchemas(array $pairs): void {
		try {
			$this->catalog->schemas()->preloadUnfiltered(ids: array_values(array_unique(array_map('intval', array_column($pairs, 'schemaId')))));
		} catch (Exception $e) {
			$this->logger->debug(message: '[MagicStatisticsHandler] Schema bulk read failed: '.$e->getMessage());
		}
	}//end preloadSchemas()
}//end class
