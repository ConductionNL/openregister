<?php

/**
 * Opens the connections of database sources, through the dependency breaker when one is set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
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

namespace OCA\OpenRegister\Service\ObjectSource;

use Doctrine\DBAL\Connection;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use WeakMap;

/**
 * The connection side of the database object source, kept apart from the
 * provider that builds and runs the statements: it opens a source's
 * connection, lets the dependency breaker refuse a source that keeps failing,
 * remembers which breaker key each connection belongs to, and counts each
 * query's outcome on that key.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class DbalSourceConnector {

	/**
	 * The breaker key of each connection this connector opened, so a query's outcome counts on its source.
	 *
	 * @var WeakMap<Connection, string>
	 */
	private WeakMap $breakerKeys;

	/**
	 * Build the connector.
	 *
	 * @param DbalConnectionFactory           $connectionFactory Opens the read-only DBAL connection.
	 * @param DependencyBreakerInterface|null $breakers          The dependency breakers; null leaves the sources unguarded.
	 */
	public function __construct(
		private readonly DbalConnectionFactory $connectionFactory,
		private readonly ?DependencyBreakerInterface $breakers = null,
	) {
		$this->breakerKeys = new WeakMap();
	}//end __construct()

	/**
	 * Open the connection an aggregation runs on, or null when the source's driver is not installed.
	 *
	 * @param SourceInterface $source The backing source.
	 *
	 * @return Connection|null The connection, or null so the caller falls back.
	 *
	 * @throws DbalObjectSourceException When the database is unreachable (503).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function connectUnlessDriverMissing(SourceInterface $source): ?Connection {
		try {
			return $this->connect(source: $source);
		} catch (DbalConnectionException $e) {
			if ($this->driverMissing(source: $source) === true) {
				return null;
			}

			throw new DbalObjectSourceException('The external database is unreachable.', 503, $e);
		}
	}//end connectUnlessDriverMissing()

	/**
	 * Open the read-only DBAL connection for a source, through the source's breaker (`source:{id}`).
	 *
	 * While the breaker is open no connection is attempted: the refusal reaches
	 * the caller as a 503, so a dead source never reads as a missing record on
	 * the find path (design D-3). A connection error counts as a failure.
	 *
	 * @param SourceInterface $source The backing source.
	 *
	 * @return Connection The connection.
	 *
	 * @throws DbalConnectionException On any connection/credential error (fail closed).
	 * @throws DependencyRefusalInterface While the source's breaker is open.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function connect(SourceInterface $source): Connection {
		if ($this->breakers === null) {
			return $this->connectionFactory->getConnection(source: $source);
		}

		return $this->connectThroughBreaker(breaker: $this->breakers, source: $source);
	}//end connect()

	/**
	 * Open a connection through the source's breaker, counting a connection error as a failure.
	 *
	 * @param DependencyBreakerInterface $breaker The dependency breakers.
	 * @param SourceInterface            $source  The backing source.
	 *
	 * @return Connection The connection.
	 *
	 * @throws DbalConnectionException On any connection/credential error.
	 * @throws DependencyRefusalInterface While the source's breaker is open.
	 */
	private function connectThroughBreaker(DependencyBreakerInterface $breaker, SourceInterface $source): Connection {
		$key = $breaker->sourceKey(sourceId: (string)$source->getId());
		$breaker->allow(key: $key);

		try {
			$connection = $this->connectionFactory->getConnection(source: $source);
		} catch (DbalConnectionException $e) {
			$breaker->recordFailure(key: $key);
			throw $e;
		}

		$this->breakerKeys[$connection] = $key;
		return $connection;
	}//end connectThroughBreaker()

	/**
	 * Count one query's outcome on the breaker of the source its connection reaches.
	 *
	 * @param Connection $connection The connection the query ran on.
	 * @param bool       $failed     Whether the query failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function countOutcome(Connection $connection, bool $failed): void {
		$breaker = $this->breakers;
		$key = ($this->breakerKeys[$connection] ?? null);
		if ($breaker === null || $key === null) {
			return;
		}

		if ($failed === true) {
			$breaker->recordFailure(key: $key);
			return;
		}

		$breaker->recordSuccess(key: $key);
	}//end countOutcome()

	/**
	 * Whether the source's configured driver extension is absent on this instance.
	 *
	 * @param SourceInterface $source The backing source.
	 *
	 * @return bool True when the driver extension is missing.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function driverMissing(SourceInterface $source): bool {
		$config = ($source->getAuthConfig() ?? []);
		$driver = (string)($config['driver'] ?? '');
		return ($this->connectionFactory->isDriverAvailable(driver: $driver) === false);
	}//end driverMissing()
}//end class
