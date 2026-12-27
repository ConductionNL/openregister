<?php

/**
 * Opens a database source's table for a write, after the fail-closed read-only checks.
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

use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use RuntimeException;

/**
 * The write gate of the database object source (design D2, fail closed),
 * kept apart from the provider that runs the statements: a view or a
 * query-backed schema is refused, an update or delete needs a primary key,
 * and the backing source must resolve and currently allow writes before a
 * connection is opened.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalWriteOpener {

	/**
	 * Build the opener.
	 *
	 * @param string              $providerId The object-source provider id named in the read-only refusal.
	 * @param DbalSourceConfig    $config     Reads the key columns, view and query flags and scalar columns.
	 * @param DbalSourceResolver  $resolver   Resolves the backing database source at write time.
	 * @param DbalSourceConnector $connector  Opens the source's connection through the breaker.
	 */
	public function __construct(
		private readonly string $providerId,
		private readonly DbalSourceConfig $config,
		private readonly DbalSourceResolver $resolver,
		private readonly DbalSourceConnector $connector,
	) {
	}//end __construct()

	/**
	 * Open a table for an insert (design D2, fail closed).
	 *
	 * @param DbalObjectRef $ref The object reference.
	 *
	 * @return DbalTarget The writable table.
	 *
	 * @throws \RuntimeException When the schema or source is read-only.
	 * @throws DbalObjectSourceException When the external database is unreachable.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function openForWrite(DbalObjectRef $ref): DbalTarget {
		$this->refuseReadOnlySchema(ref: $ref);

		return $this->openWritable(ref: $ref);
	}//end openForWrite()

	/**
	 * Open a table for an id-addressed write (update/delete), design D2, fail closed.
	 *
	 * The read-only refusal comes first, then the keyless one, then the
	 * source checks: a keyless view is refused as read-only.
	 *
	 * @param DbalObjectRef $ref The object reference, with its id.
	 *
	 * @return DbalTarget The writable table.
	 *
	 * @throws \RuntimeException When the schema or source is read-only.
	 * @throws DbalWriteException When the table has no primary key (400).
	 * @throws DbalObjectSourceException When the external database is unreachable.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function openForRowWrite(DbalObjectRef $ref): DbalTarget {
		$this->refuseReadOnlySchema(ref: $ref);

		if ($this->config->idColumns(config: $ref->config) === []) {
			throw new DbalWriteException('This external table has no primary key; rows cannot be updated or deleted.', 400);
		}

		return $this->openWritable(ref: $ref);
	}//end openForRowWrite()

	/**
	 * Refuse a write on a view or a query-backed schema.
	 *
	 * @param DbalObjectRef $ref The object reference.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the schema is a view or query-backed.
	 */
	private function refuseReadOnlySchema(DbalObjectRef $ref): void {
		if (($ref->config['isView'] ?? false) === true || $this->config->isQueryBacked(config: $ref->config) === true) {
			throw new RuntimeException($this->readOnlyError(ref: $ref));
		}
	}//end refuseReadOnlySchema()

	/**
	 * Resolve and verify the backing source AT WRITE TIME, then connect.
	 *
	 * The source must exist, be a database source, and currently have
	 * `authConfig.writable === true` — a stale schema annotation alone can
	 * never authorize a write.
	 *
	 * @param DbalObjectRef $ref The object reference.
	 *
	 * @return DbalTarget The writable table.
	 *
	 * @throws \RuntimeException When the source is not writable (read-only rejection).
	 * @throws DbalObjectSourceException When the external database is unreachable.
	 */
	private function openWritable(DbalObjectRef $ref): DbalTarget {
		$source = $this->writableSource(ref: $ref);

		try {
			$connection = $this->connector->connect(source: $source);
		} catch (DbalConnectionException $e) {
			throw new DbalObjectSourceException('The external database is unreachable.', 503, $e);
		}

		return new DbalTarget(connection: $connection, ref: $ref, columns: $this->config->scalarColumns(schema: $ref->schema));
	}//end openWritable()

	/**
	 * The backing source of a reference, when it exists and currently allows writes.
	 *
	 * @param DbalObjectRef $ref The object reference.
	 *
	 * @return SourceInterface The writable source.
	 *
	 * @throws \RuntimeException When the source is missing or not writable (read-only rejection).
	 */
	private function writableSource(DbalObjectRef $ref): SourceInterface {
		$source = $this->resolver->resolveSource(config: $ref->config);
		if ($source === null) {
			// Fail closed: an unresolvable source can never authorize a write.
			throw new RuntimeException($this->readOnlyError(ref: $ref));
		}

		$authConfig = ($source->getAuthConfig() ?? []);
		if (($authConfig['writable'] ?? false) !== true) {
			throw new RuntimeException($this->readOnlyError(ref: $ref));
		}

		return $source;
	}//end writableSource()

	/**
	 * The read-only rejection message for a reference's schema.
	 *
	 * @param DbalObjectRef $ref The object reference.
	 *
	 * @return string
	 */
	private function readOnlyError(DbalObjectRef $ref): string {
		return sprintf(
			'Schema "%s" is a read-only projection of object-source provider "%s"; writes are not allowed.',
			(string)$ref->schema->getSlug(),
			$this->providerId
		);
	}//end readOnlyError()
}//end class
