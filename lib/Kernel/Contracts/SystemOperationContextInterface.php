<?php
/**
 * SystemOperationContextInterface: the scoped elevation for trusted, code-initiated writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The system-operation scope: code (never request data) declares that a block runs as the system.
 *
 * While a block runs inside run(), RBAC treats the caller as a trusted system principal, the
 * same trust occ and CLI cron get. The scope belongs to the current PHP request and ends with
 * the block, also on an exception. Scopes nest: elevation ends when the outermost one exits.
 *
 * Inject this contract; other apps resolve it through OpenRegister's container and keep their
 * own behaviour when OpenRegister is absent. Bound to \OCA\OpenRegister\Service\SystemOperationContext.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface SystemOperationContextInterface {

	/**
	 * Run a callable inside a trusted system-operation scope.
	 *
	 * @param callable $operation The trusted operation to execute.
	 *
	 * @return mixed Whatever the callable returns.
	 */
	public function run(callable $operation);

	/**
	 * Run a callable with any active system-operation scope lifted, restoring it afterwards.
	 *
	 * @param callable $operation The operation to execute without elevation.
	 *
	 * @return mixed Whatever the callable returns.
	 */
	public function suspend(callable $operation);

	/**
	 * Run a callable as the system, and throw when the scope was not in effect while it ran.
	 *
	 * @param string   $what      What is being written, for the refusal.
	 * @param callable $operation The trusted operation.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @throws \OCA\OpenRegister\Exception\SystemContextUnavailableException When elevation did not hold.
	 */
	public function assertSystem(string $what, callable $operation);

	/**
	 * Whether a system-operation scope is in effect right now.
	 *
	 * @return bool True inside run() (and not inside an anonymous-evaluation scope).
	 */
	public function isActive(): bool;
}//end interface
