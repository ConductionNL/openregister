<?php

/**
 * The properties of a database view, read from one sample row.
 *
 * Split out of DatabaseIntrospectionService, which keeps reading tables and
 * persisting; this class only samples a view and types its values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dbal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dbal;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Derives a view's JSON-Schema properties from a single sampled row.
 */
class ViewColumnSample {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Warns when a view cannot be sampled.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Derive a view's properties from a single sample row.
	 *
	 * DBAL 3.x schema managers only introspect columns of real tables, so a
	 * view's shape is read from `SELECT * … LIMIT 1` and typed from the PHP
	 * value types. An empty view yields no properties (list-only via SELECT *).
	 *
	 * @param Connection $connection The open connection.
	 * @param string $viewName The view name.
	 *
	 * @return array<string, array<string, mixed>> Property name → JSON-Schema fragment.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function columns(Connection $connection, string $viewName): array {
		$row = $this->sampleRow(connection: $connection, viewName: $viewName);
		if (is_array($row) === false) {
			return [];
		}

		$properties = [];
		foreach ($row as $column => $value) {
			$properties[(string)$column] = $this->sampledValueType(value: $value);
		}

		return $properties;
	}//end columns()

	/**
	 * Read one row of a view with `SELECT * … LIMIT 1`, logging a warning when the view cannot be sampled.
	 *
	 * @param Connection $connection The open connection.
	 * @param string     $viewName   The view name.
	 *
	 * @return array<string, mixed>|false The sample row; false when the view is empty or could not be sampled.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function sampleRow(Connection $connection, string $viewName): array|false {
		try {
			$qb = $connection->createQueryBuilder();
			$qb->select('*')
				->from($connection->getDatabasePlatform()->quoteIdentifier($viewName))
				->setMaxResults(1);
			return $qb->executeQuery()->fetchAssociative();
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('[DbalIntrospection] could not sample view "%s": %s', $viewName, $e->getMessage())
			);
			return false;
		}
	}//end sampleRow()

	/**
	 * Type a sampled view value from its PHP type.
	 *
	 * @param mixed $value The sampled value.
	 *
	 * @return array<string, string> The JSON-Schema type fragment.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function sampledValueType(mixed $value): array {
		return match (gettype($value)) {
			'integer' => ['type' => 'integer'],
			'double' => ['type' => 'number'],
			'boolean' => ['type' => 'boolean'],
			default => ['type' => 'string'],
		};
	}//end sampledValueType()
}//end class
