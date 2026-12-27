<?php

/**
 * Resolves the database source a sourced schema reads from, and its scalar columns.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The source lookup of the database object source, kept apart from the
 * provider that connects and runs the statements: it loads the configured
 * `sourceId` in system context, accepts only a database source, and pairs it
 * with the schema's allowlisted scalar columns.
 *
 * @spec openspec/specs/dbal-source-resolution-system-context/spec.md
 */
final class DbalSourceResolver {

	/**
	 * Build the resolver.
	 *
	 * @param ConnectedSourcesInterface $sources Loads a source by id in system context.
	 * @param DbalSourceConfig          $config  Reads the scalar columns of a schema.
	 * @param LoggerInterface           $logger  Logs a source that cannot be resolved.
	 */
	public function __construct(
		private readonly ConnectedSourcesInterface $sources,
		private readonly DbalSourceConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the backing source and the allowlisted scalar column set.
	 *
	 * @param array<string, mixed> $config The object-source config block.
	 * @param Schema $schema The sourced schema.
	 *
	 * @return array{0: SourceInterface, 1: array<int, string>}|null [source, columns] or null when unresolvable.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function resolveContext(array $config, Schema $schema): ?array {
		$source = $this->resolveSource(config: $config);
		if ($source === null) {
			$this->logger->warning('[ObjectSource:dbal-source] no source resolved for schema ' . (string)$schema->getSlug());
			return null;
		}

		return [$source, $this->config->scalarColumns(schema: $schema)];
	}//end resolveContext()

	/**
	 * Load the backing database source referenced by the config `sourceId`.
	 *
	 * A `Source` referenced this way is a SYSTEM capability lookup, not a
	 * tenant-owned read: `sourceId` names shared infrastructure config (a
	 * database connection) that a schema's own `x-openregister-object-source`
	 * declares, and the schema's read RBAC is already enforced by
	 * `ObjectService::paginateObjectSource()` before this provider ever runs.
	 * Resolving the Source row itself via `ConnectedSourcesInterface::forSystem()`
	 * deliberately skips the caller's active-organisation filter — scoping the
	 * Source row by the reader's org adds no isolation (the caller never sees
	 * the Source, only the objects it serves for a schema they were already
	 * cleared to read) and previously broke every dbal-backed schema whose
	 * Source lived in a different organisation, most visibly under
	 * `saasMode: true` (openregister#2089).
	 *
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return SourceInterface|null The source, or null when not found / not a database source.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 * @spec openspec/specs/dbal-source-resolution-system-context/spec.md
	 */
	public function resolveSource(array $config): ?SourceInterface {
		$sourceId = (string)($config['sourceId'] ?? '');
		if ($sourceId === '') {
			return null;
		}

		$source = $this->loadSource(sourceId: $sourceId);
		if (self::isDatabaseSource(source: $source) === false) {
			return null;
		}

		return $source;
	}//end resolveSource()

	/**
	 * Load a source by id in system context; a source that cannot be loaded is logged and answers null.
	 *
	 * @param string $sourceId The source id.
	 *
	 * @return SourceInterface|null The source, or null when it cannot be loaded.
	 */
	private function loadSource(string $sourceId): ?SourceInterface {
		try {
			return $this->sources->forSystem(sourceId: $sourceId);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:dbal-source] could not load source "' . $sourceId . '": ' . $e->getMessage());
			return null;
		}
	}//end loadSource()

	/**
	 * Whether a loaded source is a database source.
	 *
	 * @param SourceInterface|null $source The loaded source.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public static function isDatabaseSource(?SourceInterface $source): bool {
		return $source !== null && (string)$source->getType() === 'database';
	}//end isDatabaseSource()
}//end class
