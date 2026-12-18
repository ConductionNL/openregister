<?php

/**
 * Core port: previewing the SQL of a query-backed schema.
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
 * What a caller outside Core uses of the query preview service.
 *
 * Implemented by Service/Dbal/QueryPreviewService.
 */
interface QueryPreviewInterface {

	/**
	 * The columns and first rows a query returns.
	 *
	 * @param SourceInterface $source The database source.
	 * @param string          $query  The query an administrator is writing.
	 *
	 * @return array{columns: array<int, array{name: string, type: string}>, rows: array<int, array<string, mixed>>}
	 *
	 * @throws \InvalidArgumentException When the guard refuses the query; the message names the rule.
	 * @throws \RuntimeException         When the source cannot be connected or the database refuses the query.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function preview(SourceInterface $source, string $query): array;
}//end interface
