<?php

/**
 * ExpiredObjectReader: the database side of the expired-object sweep.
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
use LogicException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the schemas that opted in to expiry and the objects that have expired.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
class ExpiredObjectReader {

	/**
	 * The table the reader is bound to by withTable().
	 *
	 * @var RegisterSchema|null
	 */
	private ?RegisterSchema $table = null;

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
	 * A reader bound to one register and schema table.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return self The bound reader.
	 */
	public function withTable(Register $register, Schema $schema): self {
		$bound        = clone $this;
		$bound->table = new RegisterSchema(register: $register, schema: $schema);

		return $bound;
	}//end withTable()

	/**
	 * The bound table.
	 *
	 * @return RegisterSchema
	 *
	 * @throws LogicException When the reader was not bound by withTable().
	 */
	private function bound(): RegisterSchema {
		return ($this->table ?? throw new LogicException('Bind the reader with withTable() first'));
	}//end bound()

	/**
	 * The schema behind a register's schema id when it opted in and its table exists, else null.
	 *
	 * @param Register $register The register.
	 * @param mixed    $schemaId The schema id.
	 *
	 * @return Schema|null
	 */
	public function optedInSchema(Register $register, mixed $schemaId): ?Schema {
		try {
			$schema = $this->sources->schemas->find((int)$schemaId);
		} catch (Throwable $error) {
			$this->logger->warning('[ExpiredObjectSweep] schema #'.(string)$schemaId.' not loadable: '.$error->getMessage(), ['app' => 'openregister']);
			return null;
		}

		if ($this->sources->expiry->declares(schema: $schema) === false) {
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
	 */
	private function expiredQuery(RegisterSchema $table, DateTimeImmutable $now): IQueryBuilder {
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
	 */
	private function load(RegisterSchema $table, string $uuid): ?ObjectEntity {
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

	/**
	 * The objects of one table whose expiry is before $now, oldest expiry first, at most $limit.
	 *
	 * @param DateTimeImmutable $now      The moment of the run.
	 * @param int               $limit    The most objects to return.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function expired(DateTimeImmutable $now, int $limit): array {
		$table = $this->bound();
		$qb    = $this->expiredQuery(table: $table, now: $now);
		$qb->select('_uuid')->orderBy('_expires', 'ASC')->setMaxResults(max(1, $limit));

		$objects = [];
		$cursor  = $qb->executeQuery();
		while (($row = $cursor->fetch()) !== false) {
			$object = $this->load(table: $table, uuid: (string)($row['_uuid'] ?? ''));
			if ($object !== null) {
				$objects[] = $object;
			}
		}

		$cursor->closeCursor();

		return $objects;
	}//end expired()

	/**
	 * How many objects of one table have an expiry before $now.
	 *
	 * @param DateTimeImmutable $now      The moment of the run.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function countExpired(DateTimeImmutable $now): int {
		$qb = $this->expiredQuery(table: $this->bound(), now: $now);
		$qb->select($qb->func()->count('*', 'expired'));
		$cursor = $qb->executeQuery();
		$count  = (int)$cursor->fetchOne();
		$cursor->closeCursor();

		return $count;
	}//end countExpired()
}//end class
