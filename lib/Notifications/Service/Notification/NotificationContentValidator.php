<?php

/**
 * Schema-save validation of a notification rule's `actions` and `message`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * Validates the `actions` and `message` of one `x-openregister-notifications` rule.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationContentValidator {

	/**
	 * Valid action `target.kind` values (foundation contract / ADR-031 dialect).
	 *
	 * @var array<int, string>
	 */
	private const VALID_ACTION_TARGET_KINDS = ['object-detail', 'route', 'url', 'task-verb'];

	/**
	 * The error code of a `url` target that is not linkable.
	 *
	 * @var string
	 */
	public const BAD_HREF = 'notification-action-bad-href';

	/**
	 * The lifecycle verbs a `task-verb` action target may name. A target
	 * names a VERB, never an author-composed URL, so a rule cannot aim a
	 * notification button anywhere it likes (flow-task-inbox-projections,
	 * design D-1).
	 *
	 * @var array<int, string>
	 */
	private const VALID_TASK_VERBS = ['claim', 'unclaim', 'complete', 'resolve', 'cancel'];

	/**
	 * Hard cap on declared action buttons — the Web Notification API renders
	 * at most two action buttons on the desktop OS popup.
	 *
	 * @var int
	 */
	private const MAX_ACTIONS = 2;

	/**
	 * Validate the optional `actions[]` array (foundation contract / ADR-031).
	 *
	 * Rules:
	 *  - `actions` MUST be an array; more than 2 entries → notification-too-many-actions.
	 *  - each action's `label` MUST be a per-locale map with at least one
	 *    non-empty locale value → otherwise notification-action-bad-label.
	 *  - each action's `target.kind` MUST be one of object-detail | route | url | task-verb
	 *    → otherwise notification-action-bad-target.
	 *  - a `task-verb` target MUST name a known lifecycle verb in `verb`
	 *    → otherwise notification-action-bad-target, naming the value.
	 *  - a `url` target MUST carry an absolute http, https or mailto `href`
	 *    → otherwise notification-action-bad-href, which refuses the schema save.
	 *
	 * @param mixed  $actions Raw value of the `actions` key.
	 * @param string $name    Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function validateActions(mixed $actions, string $name): array {
		if (is_array($actions) === false) {
			return [$this->badTarget(message: sprintf('Notification "%s" actions must be an array.', $name))];
		}

		$errors = $this->actionCountErrors(actions: $actions, name: $name);
		foreach ($actions as $idx => $action) {
			$where  = sprintf('Notification "%s" action[%s]', $name, (string)$idx);
			$errors = array_merge($errors, $this->actionErrors(action: $action, where: $where));
		}

		return $errors;
	}//end validateActions()

	/**
	 * The error for a rule declaring more actions than the Web Notification API renders.
	 *
	 * @param array<int|string, mixed> $actions The declared actions.
	 * @param string                   $name    Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}> One error, or none when the count is within bounds.
	 */
	private function actionCountErrors(array $actions, string $name): array {
		if (count($actions) <= self::MAX_ACTIONS) {
			return [];
		}

		$message = sprintf(
			'Notification "%s" declares %d actions; the Web Notification API renders at most %d.',
			$name,
			count($actions),
			self::MAX_ACTIONS
		);

		return [['code' => 'notification-too-many-actions', 'message' => $message]];
	}//end actionCountErrors()

	/**
	 * Errors for one declared action: its shape, label, `primary` flag and target.
	 *
	 * @param mixed  $action The raw action.
	 * @param string $where  Diagnostic prefix naming the rule and the action index.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function actionErrors(mixed $action, string $where): array {
		if (is_array($action) === false) {
			return [$this->badTarget(message: $where.' must be an object.')];
		}

		$errors = [];
		if ($this->hasNonEmptyLocaleValue(label: ($action['label'] ?? null)) === false) {
			$label    = $where.' label must be a per-locale map with at least one non-empty value.';
			$errors[] = ['code' => 'notification-action-bad-label', 'message' => $label];
		}

		if (array_key_exists('primary', $action) === true && is_bool($action['primary']) === false) {
			$errors[] = $this->badTarget(message: $where.' primary must be a boolean.');
		}

		return array_merge($errors, $this->actionTargetErrors(target: ($action['target'] ?? null), where: $where));
	}//end actionErrors()

	/**
	 * Whether a label is a per-locale map with at least one non-empty string.
	 *
	 * @param mixed $label The raw label.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function hasNonEmptyLocaleValue(mixed $label): bool {
		if (is_array($label) === false) {
			return false;
		}

		foreach ($label as $localeValue) {
			if (is_string($localeValue) === true && $localeValue !== '') {
				return true;
			}
		}

		return false;
	}//end hasNonEmptyLocaleValue()

	/**
	 * Errors for an action target: a recognised kind, and a known verb for a task-verb.
	 *
	 * @param mixed  $target The raw target.
	 * @param string $where  Diagnostic prefix naming the rule and the action index.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function actionTargetErrors(mixed $target, string $where): array {
		$targetKind = self::targetField(target: $target, field: 'kind');
		if (in_array($targetKind, self::VALID_ACTION_TARGET_KINDS, true) === false) {
			return [$this->unknownTargetKindError(targetKind: $targetKind, where: $where)];
		}

		if ($targetKind === 'task-verb') {
			return $this->validateTaskVerbTarget(target: $target, where: $where);
		}

		if ($targetKind === 'url') {
			return $this->urlTargetErrors(href: (string)($target['href'] ?? ''), where: $where);
		}

		if ((new ObjectDetailSection())->refuses(target: $target) === true) {
			return [$this->badTarget(message: $where.' target.section must be a section id of lowercase letters, digits and dashes.')];
		}

		return [];
	}//end actionTargetErrors()

	/**
	 * The error for an action target whose kind is not a recognised one.
	 *
	 * @param string $targetKind The declared kind ('' when the target is not an object).
	 * @param string $where      Diagnostic prefix naming the rule and the action index.
	 *
	 * @return array{code: string, message: string}
	 */
	private function unknownTargetKindError(string $targetKind, string $where): array {
		return [
			'code' => 'notification-action-bad-target',
			'message' => sprintf(
				'%s target.kind "%s" is not in [%s].',
				$where,
				$targetKind,
				implode(', ', self::VALID_ACTION_TARGET_KINDS)
			),
		];
	}//end unknownTargetKindError()

	/**
	 * Errors for a `url` target: it MUST be a link the dispatcher will deliver.
	 *
	 * @param string $href  The declared URL.
	 * @param string $where Diagnostic prefix naming the rule and the action index.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function urlTargetErrors(string $href, string $where): array {
		if ((new LinkableUrl())->accepts(href: $href) === true) {
			return [];
		}

		$message = sprintf(
			'%s target.href "%s" is not an absolute URL with a scheme in [%s].',
			$where,
			$href,
			implode(', ', LinkableUrl::SCHEMES)
		);

		return [['code' => self::BAD_HREF, 'message' => $message]];
	}//end urlTargetErrors()

	/**
	 * Validate a `task-verb` action target: it MUST name a lifecycle verb from
	 * the closed list, never an author-composed URL.
	 *
	 * @param mixed  $target The raw target (already known to be kind task-verb).
	 * @param string $where  Diagnostic prefix naming the rule and the action index.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-binary-decision-is-decidable-from-the-notification
	 */
	private function validateTaskVerbTarget(mixed $target, string $where): array {
		$verb = self::targetField(target: $target, field: 'verb');
		if (in_array($verb, self::VALID_TASK_VERBS, true) === true) {
			return [];
		}

		$message = sprintf(
			'%s target.verb "%s" is not a task lifecycle verb in [%s].',
			$where,
			$verb,
			implode(', ', self::VALID_TASK_VERBS)
		);

		return [$this->badTarget(message: $message)];
	}//end validateTaskVerbTarget()

	/**
	 * One field of an action target, as a string; empty when the target is not an object.
	 *
	 * @param mixed  $target The `target` value of an action.
	 * @param string $field  The field, `kind` or `verb`.
	 *
	 * @return string The field's value, or ''.
	 */
	private static function targetField(mixed $target, string $field): string {
		if (is_array($target) === false) {
			return '';
		}

		return (string)($target[$field] ?? '');
	}//end targetField()

	/**
	 * Validate the optional `message` field (notification body).
	 *
	 * Mirrors the `subject` shape contract exactly: either a single
	 * non-empty template string OR a per-locale map ({nl: "...", en: "..."}
	 * optionally prefixed with `defaultLocale: <code>`). Every malformed
	 * shape returns a single `notification-bad-message` error so leaf
	 * authors get one canonical error code for a broken body template.
	 *
	 * @param mixed  $message Raw value of the `message` key.
	 * @param string $name    Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function validateMessage(mixed $message, string $name): array {
		if (is_array($message) === true) {
			return $this->messageMapErrors(message: $message, name: $name);
		}

		if (is_string($message) === false) {
			return [$this->badMessage(message: sprintf('Notification "%s" message must be a string or a per-locale map.', $name))];
		}

		if ($message === '') {
			return [$this->badMessage(message: sprintf('Notification "%s" message must be a non-empty string when present.', $name))];
		}

		return [];
	}//end validateMessage()

	/**
	 * Errors for a per-locale message map: at least one locale, each a
	 * non-empty string, and a `defaultLocale` that names one of them.
	 *
	 * @param array<int|string, mixed> $message The message map.
	 * @param string                   $name    Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function messageMapErrors(array $message, string $name): array {
		$errors = $this->messageLocaleErrors(message: $message, name: $name);

		$defaultLocale = $this->undeclaredDefaultLocale(map: $message);
		if ($defaultLocale !== null) {
			$errors[] = $this->badMessage(
				message: sprintf(
					'Notification "%s" message defaultLocale "%s" is not declared in the message map.',
					$name,
					$defaultLocale
				)
			);
		}

		return $errors;
	}//end messageMapErrors()

	/**
	 * Errors for a message map's locales: at least one, each a non-empty string.
	 *
	 * @param array<int|string, mixed> $message The message map.
	 * @param string                   $name    Notification name (for diagnostics).
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function messageLocaleErrors(array $message, string $name): array {
		$errors = [];
		if (count(self::localeKeys(message: $message)) === 0) {
			$errors[] = $this->badMessage(
				message: sprintf('Notification "%s" message map must declare at least one locale (e.g. nl, en).', $name)
			);
		}

		return array_merge($errors, $this->emptyLocaleValueErrors(message: $message, name: $name));
	}//end messageLocaleErrors()

	/**
	 * One error per declared locale whose message is not a non-empty string.
	 *
	 * @param array<string, mixed> $message The per-locale message map.
	 * @param string               $name    The notification name, for the messages.
	 *
	 * @return array<int, array{code: string, message: string}> The errors.
	 */
	private function emptyLocaleValueErrors(array $message, string $name): array {
		$errors = [];
		foreach (self::localeKeys(message: $message) as $localeKey) {
			if (is_string($message[$localeKey]) === false || $message[$localeKey] === '') {
				$errors[] = $this->badMessage(
					message: sprintf('Notification "%s" message for locale "%s" must be a non-empty string.', $name, $localeKey)
				);
			}
		}

		return $errors;
	}//end emptyLocaleValueErrors()

	/**
	 * The locale keys of a message map: every string key except `defaultLocale`.
	 *
	 * @param array<string, mixed> $message The per-locale message map.
	 *
	 * @return array<int|string, string> The locale keys.
	 */
	private static function localeKeys(array $message): array {
		return array_filter(
			array_keys($message),
			static fn ($key): bool => $key !== 'defaultLocale' && is_string($key) === true
		);
	}//end localeKeys()

	/**
	 * The declared `defaultLocale` of a subject or message map when it does
	 * not name a locale the map declares, as it appears in a diagnostic.
	 *
	 * A non-scalar is named by its type, since casting it would only print
	 * "Array".
	 *
	 * @param array<mixed, mixed> $map The subject or message map.
	 *
	 * @return string|null Null when the map declares no default or a declared one.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function undeclaredDefaultLocale(array $map): ?string {
		if (isset($map['defaultLocale']) === false) {
			return null;
		}

		$defaultLocale = $map['defaultLocale'];
		if (is_string($defaultLocale) === true && isset($map[$defaultLocale]) === true) {
			return null;
		}

		if (is_scalar($defaultLocale) === true) {
			return (string)$defaultLocale;
		}

		return get_debug_type($defaultLocale);
	}//end undeclaredDefaultLocale()

	/**
	 * A `notification-bad-message` error.
	 *
	 * @param string $message The diagnostic.
	 *
	 * @return array{code: string, message: string}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function badMessage(string $message): array {
		return ['code' => 'notification-bad-message', 'message' => $message];
	}//end badMessage()

	/**
	 * A `notification-action-bad-target` error.
	 *
	 * @param string $message The explanation.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private function badTarget(string $message): array {
		return ['code' => 'notification-action-bad-target', 'message' => $message];
	}//end badTarget()
}//end class
