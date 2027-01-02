<?php

/**
 * OpenRegister CustomScopeEvaluatingEvent
 *
 * Dispatched by `PermissionHandlerInterface::evaluatePermission()` when the
 * action being checked is NOT one of the canonical five
 * (`read`, `create`, `update`, `delete`, `list`). Consuming apps that
 * declare custom action verbs on a register (per the rbac-scopes
 * change, decision 2026-05-02 option A) listen for this event and
 * contribute a verdict via `allow()` / `deny()`.
 *
 * Verdict semantics:
 *  - The first listener to call `allow()` wins; the verdict is final
 *    for the dispatch and PermissionHandlerInterface returns true.
 *  - The first listener to call `deny()` wins (same precedence as
 *    `allow()` — first non-null verdict short-circuits the chain).
 *  - When no listener votes, PermissionHandlerInterface falls through to the
 *    standard rule chain (which will likely deny because the static
 *    rules don't recognise the verb).
 *
 * Listeners MUST NOT swallow exceptions silently — uncaught
 * exceptions are propagated by NC's event dispatcher and surface
 * as a permission failure.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionCheck;
use OCP\EventDispatcher\Event;

/**
 * Event dispatched when a custom (non-canonical) action verb is being
 * evaluated against the RBAC rule chain. Listeners MAY contribute a
 * verdict via `allow()` / `deny()`.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class CustomScopeEvaluatingEvent extends Event {
	use CustomScopeAccessors;

	/**
	 * Resolved verdict, or null when no listener has voted yet.
	 *
	 * @var boolean|null
	 */
	private ?bool $verdict = null;

	/**
	 * Schema being checked.
	 *
	 * @var Schema
	 */
	private readonly Schema $schema;

	/**
	 * Custom (non-canonical) action verb.
	 *
	 * @var string
	 */
	private readonly string $action;

	/**
	 * User ID, or null for anonymous.
	 *
	 * @var string|null
	 */
	private readonly ?string $userId;

	/**
	 * User's group memberships at evaluation time.
	 *
	 * @var string[]
	 */
	private readonly array $userGroups;

	/**
	 * Object the action is targeting, when there is one.
	 *
	 * @var ObjectEntity|null
	 */
	private readonly ?ObjectEntity $object;

	/**
	 * Constructor. Reads the schema, action, user, groups and object from the check once, so a later
	 * change to the check does not change the event.
	 *
	 * @param PermissionCheck $check The check being evaluated, its caller's groups resolved.
	 */
	public function __construct(PermissionCheck $check) {
		parent::__construct();
		$this->schema     = $check->schema;
		$this->action     = $check->action;
		$this->userId     = $check->userId;
		$this->userGroups = $check->userGroups;
		$this->object     = $check->object;
	}//end __construct()

	/**
	 * Group memberships of the user at evaluation time.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-7
	 */
	public function getUserGroups(): array {
		return $this->userGroups;
	}//end getUserGroups()

	/**
	 * Object the action is targeting, when one is supplied.
	 *
	 * @return ObjectEntity|null Target object, or null when none was supplied.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-7
	 */
	public function getObject(): ?ObjectEntity {
		return $this->object;
	}//end getObject()

	/**
	 * Vote allow. The first listener to call this OR `deny()` wins;
	 * subsequent calls are ignored so the verdict order remains
	 * deterministic regardless of listener registration order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-7
	 */
	public function allow(): void {
		if ($this->verdict === null) {
			$this->verdict = true;
		}
	}//end allow()

	/**
	 * Vote deny. See `allow()` for verdict-order semantics.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-7
	 */
	public function deny(): void {
		if ($this->verdict === null) {
			$this->verdict = false;
		}
	}//end deny()

	/**
	 * Resolved verdict, or null when no listener voted.
	 *
	 * @return bool|null The verdict, or null when no listener has voted.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-7
	 */
	public function getVerdict(): ?bool {
		return $this->verdict;
	}//end getVerdict()

	/**
	 * Whether any listener has cast a verdict.
	 *
	 * @return bool True when at least one listener has voted.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-7
	 */
	public function hasVerdict(): bool {
		return $this->verdict !== null;
	}//end hasVerdict()
}//end class
