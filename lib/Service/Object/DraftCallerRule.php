<?php

/**
 * The one rule every explicit draft guard asks: is this stored draft kept from THIS caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCA\OpenRegister\Service\AnonymousEvaluationContext;
use OCA\OpenRegister\Service\SystemOperationContext;

/**
 * Who a draft is kept from: everybody but its owner, an administrator and a system caller.
 *
 * DraftStatusPolicy::keptFrom() answers for a named owner; this adds who the
 * caller is, the same way the read path does
 * (MagicRbacHandler::isTrustedSystemCaller()): an administrator is not kept
 * from a draft, and neither is a system caller without a user (the command
 * line, or code inside a SystemOperationContext) unless it asked to be judged
 * as nobody (AnonymousEvaluationContext). An anonymous web caller is kept.
 * Every guard that looks a draft up past the read rule (single save, bulk
 * save, single and bulk delete, permission check, related-objects list) asks
 * here, so none of them can answer differently.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
 */
class DraftCallerRule {

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * Constructor.
	 *
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 */
	public function __construct(
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;
	}//end __construct()

	/**
	 * Whether a stored draft is kept from this caller.
	 *
	 * @param DraftSubject $subject The stored object and its schema.
	 * @param DraftCaller  $caller  Who asks, whether they administer and whether PHP runs on the command line.
	 *
	 * @return bool True when the caller may not touch it.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Both contexts are ambient static markers by design.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
	 */
	public function keptFromCaller(DraftSubject $subject, DraftCaller $caller): bool {
		// Open to the caller: not a draft kept from them, or the caller is an admin.
		if ((new DraftStatusPolicy())->keptFrom(subject: $subject, userId: $caller->userId) === false || $caller->isAdmin === true) {
			return false;
		}

		if ($caller->userId === null) {
			return $this->keptFromNoUser(commandLine: $caller->commandLine);
		}

		return true;
	}//end keptFromCaller()

	/**
	 * Whether a draft is kept from a caller without a user.
	 *
	 * Kept inside an anonymous evaluation; otherwise kept unless the call runs on
	 * the command line or inside a system operation.
	 *
	 * @param bool|null $commandLine Whether the call runs on the command line; null reads PHP_SAPI.
	 *
	 * @return bool True when the draft is kept from the caller
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AnonymousEvaluationContext is the request-scoped marker every guard reads.
	 */
	private function keptFromNoUser(?bool $commandLine): bool {
		if (AnonymousEvaluationContext::isActive() === true) {
			return true;
		}

		$cli = ($commandLine ?? (PHP_SAPI === 'cli'));

		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		return $cli === false && ($this->systemScope ?? new SystemOperationContext())->isActive() === false;
	}//end keptFromNoUser()
}//end class
