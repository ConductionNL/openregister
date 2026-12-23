<?php

/**
 * Contract for the forced-anonymous evaluation scope.
 *
 * @category  Kernel
 * @package   OCA\OpenRegister\Kernel\Contracts
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The forced-anonymous scope: code (never request data) declares that a block is judged as nobody.
 *
 * While a block runs inside run(), RBAC evaluates access as an anonymous caller, whatever session
 * or process the code runs in: the CLI bypass and the system-operation scope are withheld. The
 * scope belongs to the current PHP request and ends with the block, also on an exception. Scopes
 * nest. There is no setter: nothing a request carries can switch it on or off (WOO-578).
 *
 * Bound to \OCA\OpenRegister\Service\AnonymousEvaluationContext.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface AnonymousEvaluationContextInterface {

	/**
	 * Execute an operation inside a forced-anonymous evaluation scope.
	 *
	 * @param callable $operation The operation to run.
	 *
	 * @return mixed Whatever the operation returns.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function run(callable $operation);

	/**
	 * Whether a forced-anonymous evaluation scope is active.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function isActive(): bool;
}//end interface
