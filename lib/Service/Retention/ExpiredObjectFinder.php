<?php

/**
 * ExpiredObjectFinder: reads the expired rows of an opted-in table for the expired-object sweep.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The read side of ExpiredObjectStore: which schemas opted in, and which of their rows expired.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
final class ExpiredObjectFinder {

	/**
	 * Constructor.
	 *
	 * @param ExpiredObjectSources $sources The mappers and the connection.
	 * @param LoggerInterface      $logger  The logger.
	 */
	public function __construct(
		private readonly ExpiredObjectSources $sources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The schema behind a register's schema id when it opted in and its table exists, else null.
	 *
	 * @param Register $register The register.
	 * @param mixed    $schemaId The schema id.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function optedInSchema(Register $register, mixed $schemaId): ?Schema {
		try {
			$schema = $this->sources->schemas->find((int)$schemaId);
		} catch (Throwable $error) {
			$this->logger->warning('[ExpiredObjectSweep] schema #'.(string)$schemaId.' not loadable: '.$error->getMessage(), ['app' => 'openregister']);
			return null;
		}

		if (ExpiryDeclaration::of(schema: $schema) === null) {
			return null;
		}

		if ($this->sources->magic->tableExistsForRegisterSchema(register: $register, schema: $schema) === false) {
			return null;
		}

		return $schema;
	}//end optedInSchema()

	/**
	 * The base query for a table's rows, not in the trash, with an expiry before $now.
	 *
	 * @param RegisterSchema    $table The register and schema of the table.
	 * @param DateTimeImmutable $now   The moment of the run.
	 *
	 * @return IQueryBuilder
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function expiredQuery(RegisterSchema $table, DateTimeImmutable $now): IQueryBuilder {
		$qb = $this->sources->db->getQueryBuilder();
		$qb->from($this->sources->magic->getTableNameForRegisterSchema(register: $table->register, schema: $table->schema))
			->where($qb->expr()->isNotNull('_expires'))
			->andWhere($qb->expr()->lt('_expires', $qb->createNamedParameter($now->format('Y-m-d H:i:s'))))
			// A deleted object keeps its expiry in the trash: without this every run would take it again.
			->andWhere($qb->expr()->isNull('_deleted'));

		return $qb;
	}//end expiredQuery()

	/**
	 * One object of a table by uuid, or null when it cannot be read.
	 *
	 * @param RegisterSchema $table The register and schema of the table.
	 * @param string         $uuid  The uuid.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function load(RegisterSchema $table, string $uuid): ?ObjectEntity {
		if ($uuid === '') {
			return null;
		}

		try {
			return $this->sources->magic->find($uuid, $table->register, $table->schema, false, false, false);
		} catch (Throwable $error) {
			$this->logger->warning('[ExpiredObjectSweep] object '.$uuid.' not loadable: '.$error->getMessage(), ['app' => 'openregister']);
			return null;
		}
	}//end load()
}//end class
