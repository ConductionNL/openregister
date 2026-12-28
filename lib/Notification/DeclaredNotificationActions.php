<?php

/**
 * OpenRegister DeclaredNotificationActions
 *
 * Renders the action buttons a schema declares on an object notification:
 * the recipient-localised label, the absolute link and the whitelisted
 * request type of each resolved action.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notification;

use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;

/**
 * The schema-declared action buttons of one AnnotationNotifier notification.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class DeclaredNotificationActions {

	/**
	 * Constructor.
	 *
	 * @param IFactory        $factory L10N factory that translates an English label into the recipient's locale.
	 * @param ObjectDeepLinks $links   Its URL generator makes a path-only action link absolute.
	 */
	public function __construct(
		private readonly IFactory $factory,
		private readonly ObjectDeepLinks $links,
	) {
	}//end __construct()

	/**
	 * Add the declared actions, and the "View" fallback when none of them rendered.
	 *
	 * Declared actions render when the rule provided any. The implicit "View"
	 * action is the fallback when no declared action rendered — none declared
	 * (back-compat) or every one resolved to an empty link — so a notification
	 * never ships with zero actions when an object-detail target exists.
	 *
	 * @param NotificationPrepareRun $run        The notification, its localiser and locale.
	 * @param mixed                  $actions    The notification's `_actions` parameter.
	 * @param string|null            $objectLink The absolute link to the object, or null when there is none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 */
	public function addAll(NotificationPrepareRun $run, mixed $actions, ?string $objectLink): void {
		if (is_array($actions) === true && count($actions) > 0) {
			$this->add(run: $run, actions: $actions);
		}

		if ($run->rendered === 0 && $objectLink !== null) {
			$this->addViewAction(run: $run, link: $objectLink);
		}
	}//end addAll()

	/**
	 * Render the schema-declared action buttons via addParsedAction().
	 *
	 * Each action carries a per-locale `label` map, a `primary` flag, a
	 * pre-resolved absolute `url` (resolved server-side by the dispatcher
	 * through OR RBAC) and an optional `method`. The recipient's locale
	 * label wins, falling back to `en` then the first available locale.
	 *
	 * A `task-verb` target arrives with `method: POST` and is rendered as a
	 * state-changing action; everything else is a link the client opens
	 * (WEB): the notifications app sends any other type as a background
	 * request and then drops the notification. The method is whitelisted
	 * here so a resolved action can never smuggle an arbitrary verb into the
	 * client.
	 *
	 * @param NotificationPrepareRun $run     The notification, the recipient locale and the count so far.
	 * @param array<int, mixed>      $actions Resolved actions (each element validated at runtime).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-binary-decision-is-decidable-from-the-notification
	 */
	public function add(NotificationPrepareRun $run, array $actions): void {
		foreach ($actions as $action) {
			if (is_array($action) === true) {
				$this->addDeclaredAction(run: $run, action: $action);
			}
		}
	}//end add()

	/**
	 * Render one declared action, unless it resolved to an empty link.
	 *
	 * Nextcloud's notification API returns PARSED actions only, so an action
	 * added with addAction() never reached the client. The raw label is a
	 * short key (Nextcloud caps it at 32 characters); the person reads the
	 * parsed label.
	 *
	 * @param NotificationPrepareRun $run    The notification, the recipient locale and the count so far.
	 * @param array<string, mixed>   $action One resolved action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function addDeclaredAction(NotificationPrepareRun $run, array $action): void {
		$url = $this->actionUrl(action: $action);
		if ($url === '') {
			return;
		}

		$actionObject = $run->notification->createAction();
		$actionObject->setLabel('action-'.$run->rendered)
			->setParsedLabel($this->actionLabel(action: $action, languageCode: $run->languageCode))
			->setPrimary((bool)($action['primary'] ?? false))
			->setLink($url, $this->actionMethod(action: $action));
		$run->notification->addParsedAction($actionObject);
		$run->rendered++;
	}//end addDeclaredAction()

	/**
	 * The absolute link of a declared action, or '' when it has none.
	 *
	 * The dispatcher returns a registry deep link as a path, so a browser
	 * keeps the page's own port. Nextcloud refuses a relative action link
	 * and the whole notification then failed to render.
	 *
	 * @param array<string, mixed> $action One resolved action.
	 *
	 * @return string The absolute url, or ''.
	 */
	private function actionUrl(array $action): string {
		$url = (string)($action['url'] ?? '');
		if (str_starts_with($url, '/') === true) {
			return $this->links->urls->getAbsoluteURL($url);
		}

		return $url;
	}//end actionUrl()

	/**
	 * The label of a declared action: the recipient's locale, else `en`
	 * translated through OpenRegister's catalogue into the recipient's
	 * locale, else the first, else "Open".
	 *
	 * @param array<string, mixed> $action       One resolved action.
	 * @param string               $languageCode The recipient's locale.
	 *
	 * @return string The parsed label.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function actionLabel(array $action, string $languageCode): string {
		$labelMap = ($action['label'] ?? []);
		if (is_array($labelMap) === false) {
			return 'Open';
		}

		if (isset($labelMap[$languageCode]) === true) {
			return (string)$labelMap[$languageCode];
		}

		if (isset($labelMap['en']) === true) {
			return $this->englishLabelIn(label: (string)$labelMap['en'], languageCode: $languageCode);
		}

		return self::firstLabel(labelMap: $labelMap);
	}//end actionLabel()

	/**
	 * The first label of the map, else "Open".
	 *
	 * @param array<array-key, mixed> $labelMap The labels by locale.
	 *
	 * @return string The fallback label.
	 */
	private static function firstLabel(array $labelMap): string {
		$firstLabel = reset($labelMap);
		if ($firstLabel !== false) {
			return (string)$firstLabel;
		}

		return 'Open';
	}//end firstLabel()

	/**
	 * An English action label in the recipient's language when the catalogue
	 * has it, the English label otherwise. A label with a `%` is not looked
	 * up, since the catalogue would read it as a format string.
	 *
	 * @param string $label        The English label.
	 * @param string $languageCode The recipient's locale.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function englishLabelIn(string $label, string $languageCode): string {
		if ($label === '' || $languageCode === 'en' || str_contains($label, '%') === true) {
			return $label;
		}

		$translated = $this->factory->get('openregister', $languageCode)->t($label);
		if ($translated === '') {
			return $label;
		}

		return $translated;
	}//end englishLabelIn()

	/**
	 * The request type of a declared action: POST, PUT or DELETE as declared,
	 * a link to open (WEB) for GET and anything else.
	 *
	 * @param array<string, mixed> $action One resolved action.
	 *
	 * @return string WEB, POST, PUT or DELETE.
	 */
	private function actionMethod(array $action): string {
		$method = strtoupper((string)($action['method'] ?? 'GET'));
		if (in_array($method, ['POST', 'PUT', 'DELETE'], true) === false) {
			return IAction::TYPE_WEB;
		}

		return $method;
	}//end actionMethod()

	/**
	 * Attach the primary "View" action, linking where the notification links.
	 *
	 * @param NotificationPrepareRun $run  The notification and the recipient's localiser.
	 * @param string                 $link The absolute link to the object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-object-notification-must-link-to-the-object
	 */
	private function addViewAction(NotificationPrepareRun $run, string $link): void {
		$action = $run->notification->createAction();
		$action->setLabel('view')
			->setParsedLabel($run->l->t('View'))
			->setPrimary(true)
			->setLink($link, IAction::TYPE_WEB);
		$run->notification->addParsedAction($action);
	}//end addViewAction()
}//end class
