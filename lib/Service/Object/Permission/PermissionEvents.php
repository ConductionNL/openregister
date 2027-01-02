<?php

/**
 * OpenRegister permission events: the telemetry and custom-scope listener dispatch of a permission check
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use Closure;
use Exception;
use OCA\OpenRegister\Event\ActionEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use OCA\OpenRegister\Event\EvaluatedSchemaAction;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheck;

/**
 * The events a permission check dispatches: the per-action telemetry event,
 * and the custom-scope vote apps cast on a verb with its paired telemetry.
 *
 * Moved out of PermissionHandler without a behaviour change (#23744). The
 * handler's warning log and its permission catalogue come in as closures, so
 * log lines still name the handler and the catalogue is built only when needed.
 *
 * @spec openspec/specs/declared-actions/spec.md
 */
final class PermissionEvents {

	/**
	 * Constructor.
	 *
	 * @param PermissionRuleServices                      $rules       The event dispatcher, when there is one.
	 * @param Closure(string, array<string, mixed>): void $warn        Logs a warning with its facts.
	 * @param Closure(string): bool                       $isGrantable Whether an app declares a verb.
	 */
	public function __construct(
		private readonly PermissionRuleServices $rules,
		private readonly Closure $warn,
		private readonly Closure $isGrantable,
	) {
	}//end __construct()

	/**
	 * Dispatch the per-action telemetry event.
	 *
	 * Best-effort in every direction: no dispatcher means no event, and a
	 * listener that throws is caught and logged. Audit must never be able to
	 * change an access decision — and a decision that has already been cached
	 * and returned cannot be un-made by an observer anyway, so swallowing here
	 * keeps the failure honest instead of surfacing it as a permission error.
	 *
	 * @param PermissionAsk $ask     The question.
	 * @param bool          $granted The final verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	public function actionEvaluated(PermissionAsk $ask, bool $granted): void {
		if ($this->rules->eventDispatcher === null) {
			return;
		}

		try {
			$this->rules->eventDispatcher->dispatchTyped(
				new ActionEvaluatedEvent(
					asked: new EvaluatedSchemaAction(schema: $ask->schema, action: $ask->action, userId: $ask->userId),
					granted: $granted,
					object: $ask->object
				)
			);
		} catch (\Throwable $e) {
			($this->warn)(
				'[PermissionHandler] ActionEvaluatedEvent dispatch failed; verdict unaffected',
				['action' => $ask->action, 'granted' => $granted, 'error' => $e->getMessage()]
			);
		}
	}//end actionEvaluated()

	/**
	 * Dispatch `CustomScopeEvaluatingEvent` and collect a listener
	 * verdict. Returns null when no listener voted so the caller can
	 * fall through to the standard rule chain.
	 *
	 * @param PermissionCheck $check The check, its caller's groups resolved.
	 *
	 * @return bool|null Listener verdict, or null when no listener voted.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	public function customScopeVerdict(PermissionCheck $check): ?bool {
		$event = new CustomScopeEvaluatingEvent(check: $check);
		if ($this->listenersRan(event: $event) === false) {
			return false;
		}

		return $this->listenerVerdict(check: $check, event: $event);
	}//end customScopeVerdict()

	/**
	 * Run the custom-scope listeners; false when one crashed.
	 *
	 * SECURITY: fail CLOSED. A listener exception means the app that owns the
	 * verdict for this verb is unavailable. For verbs the standard rule chain has no
	 * opinion on (the common case for custom verbs like ZGW `besluit_nemen`), falling
	 * through to "deny by default" is acceptable, but for verbs where a listener has
	 * previously voted ALLOW, returning null lets the standard chain re-decide and
	 * potentially open access. The caller treats this false as a deny vote so a
	 * crashed listener cannot upgrade-to-allow.
	 *
	 * @param CustomScopeEvaluatingEvent $event The event.
	 *
	 * @return bool True when every listener ran.
	 */
	private function listenersRan(CustomScopeEvaluatingEvent $event): bool {
		try {
			$this->rules->eventDispatcher?->dispatchTyped($event);
		} catch (Exception $e) {
			($this->warn)(
				'[PermissionHandler] CustomScopeEvaluatingEvent dispatch failed — denying',
				['action' => $event->getAction(), 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end listenersRan()

	/**
	 * The listeners' vote, reported to telemetry; null when nobody voted.
	 *
	 * @param PermissionCheck            $check The check.
	 * @param CustomScopeEvaluatingEvent $event The event after the listeners ran.
	 *
	 * @return bool|null The vote.
	 */
	private function listenerVerdict(PermissionCheck $check, CustomScopeEvaluatingEvent $event): ?bool {
		if ($event->hasVerdict() === false) {
			return null;
		}

		$verdict = (bool) $event->getVerdict();
		$this->warnWhenVerbUndeclared(check: $check, verdict: $verdict);
		$this->customScopeEvaluated(check: $check, verdict: $verdict);

		return $verdict;
	}//end listenerVerdict()

	/**
	 * Report a listener deciding a verb no app declares.
	 *
	 * The opposite configuration error to a declared verb nobody evaluates, and the
	 * more dangerous one: the verb works, and it is invisible to every role editor
	 * and every audit that reads the catalogue. It is NOT refused here, because
	 * refusing would break the apps that vote today and were written before
	 * declarations existed. It is reported, which is what design D-2 asks for: a
	 * configuration error surfaced, never a silent grant.
	 *
	 * @param PermissionCheck $check   The check.
	 * @param bool            $verdict The listener's verdict.
	 *
	 * @return void
	 */
	private function warnWhenVerbUndeclared(PermissionCheck $check, bool $verdict): void {
		if (($this->isGrantable)($check->action) === true) {
			return;
		}

		($this->warn)(
			'[PermissionHandler] A listener decided a verb no app declares; it cannot be offered or audited',
			['action' => $check->action, 'verdict' => $verdict, 'schemaId' => $check->schema->getId()]
		);
	}//end warnWhenVerbUndeclared()

	/**
	 * Dispatch the paired telemetry event for a listener's verdict. Best-effort;
	 * listener exceptions are caught and logged so telemetry can never block the
	 * permission verdict.
	 *
	 * @param PermissionCheck $check   The check.
	 * @param bool            $verdict Final verdict.
	 *
	 * @return void
	 */
	private function customScopeEvaluated(PermissionCheck $check, bool $verdict): void {
		try {
			$this->rules->eventDispatcher?->dispatchTyped(
				new CustomScopeEvaluatedEvent(
					asked: new EvaluatedSchemaAction(schema: $check->schema, action: $check->action, userId: $check->userId),
					verdict: $verdict,
					fromListener: true
				)
			);
		} catch (Exception $e) {
			($this->warn)(
				'[PermissionHandler] CustomScopeEvaluatedEvent dispatch failed',
				['action' => $check->action, 'error' => $e->getMessage()]
			);
		}
	}//end customScopeEvaluated()
}//end class
