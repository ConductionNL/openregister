<?php

/**
 * DbalReadGuards — what guards a DBAL object source's reads: the read-only
 * statement scope, the single-read SQL guard and the dependency breakers.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;

/**
 * The guards {@see DbalObjectSourceProvider} reads through. An absent scope or
 * guard is the default one; absent breakers leave the sources unguarded.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalReadGuards {

	/**
	 * Runs a query-backed read read-only with a statement timeout (design D-2).
	 *
	 * @var ReadOnlyReadScope
	 */
	public readonly ReadOnlyReadScope $readScope;

	/**
	 * Refuses a query-backed schema's SQL that is not a single read (design D-1).
	 *
	 * @var ReadOnlyQueryGuard
	 */
	public readonly ReadOnlyQueryGuard $queryGuard;

	/**
	 * Constructor.
	 *
	 * @param ReadOnlyReadScope|null          $readScope  Runs a query-backed read read-only with a statement timeout.
	 * @param ReadOnlyQueryGuard|null         $queryGuard Refuses a query-backed schema's SQL that is not a single read.
	 * @param DependencyBreakerInterface|null $breakers   The dependency breakers; null leaves the sources unguarded.
	 *
	 * @return void
	 */
	public function __construct(
		?ReadOnlyReadScope $readScope = null,
		?ReadOnlyQueryGuard $queryGuard = null,
		public readonly ?DependencyBreakerInterface $breakers = null,
	) {
		$this->readScope  = ($readScope ?? new ReadOnlyReadScope());
		$this->queryGuard = ($queryGuard ?? new ReadOnlyQueryGuard());
	}//end __construct()
}//end class
