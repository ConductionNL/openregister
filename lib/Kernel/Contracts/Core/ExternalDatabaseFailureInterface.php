<?php

/**
 * Core port: a failure of an external (DBAL) object source.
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

use Throwable;

/**
 * A sanitized external-database failure that carries the HTTP status it should surface as.
 *
 * Core's object-source read and write exceptions implement it, so callers outside
 * Core can recognise, rethrow and render them without naming the classes.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
interface ExternalDatabaseFailureInterface extends Throwable {

	/**
	 * The HTTP status this failure should surface as.
	 *
	 * @return int The status code.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function getStatusCode(): int;

	/**
	 * What failed against the external database: `read` or `write`.
	 *
	 * @return string The operation.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function operation(): string;
}//end interface
