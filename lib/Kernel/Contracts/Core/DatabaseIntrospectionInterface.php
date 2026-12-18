<?php

/**
 * Core port: introspecting a database source into a virtual register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;


use OCA\OpenRegister\Kernel\Contracts\SourceInterface;

/**
 * What a caller outside Core uses of the database introspection service.
 *
 * Implemented by Service/Dbal/DatabaseIntrospectionService, bound as the same
 * shared instance as Service/Dbal/DatabaseIntrospectionServiceInterface (which
 * extends it).
 */
interface DatabaseIntrospectionInterface {

	/**
	 * Introspect a source and persist the register + schemas idempotently.
	 *
	 * @param SourceInterface $source The `type: database` source to introspect.
	 *
	 * @return array{register: int, created: array<int, string>, updated: array<int, string>, drift: array<int, array<string, mixed>>}
	 *
	 * @throws \RuntimeException When the source cannot be connected.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function introspect(SourceInterface $source): array;

	/**
	 * The user tables and views of a source, for an administrator to pick from.
	 *
	 * @param SourceInterface $source The `type: database` source.
	 *
	 * @return array{tables: array<int, string>, views: array<int, string>, chosen: array<int, string>}
	 *
	 * @throws \RuntimeException When the source cannot be connected.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function listTables(SourceInterface $source): array;
}//end interface
