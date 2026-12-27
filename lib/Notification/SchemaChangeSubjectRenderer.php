<?php

/**
 * Renders the notice of a breaking schema change.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notification;

use OCP\IL10N;
use OCP\Notification\IAction;
use OCP\Notification\INotification;

/**
 * `schema_breaking_change`: names the schema and the new version, carries the
 * administrator's note when there is one, and links to the changelog. Rendered
 * in the recipient's language by the IL10N the Notifier passes.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */
class SchemaChangeSubjectRenderer extends SubjectRenderer {

	/**
	 * Render the notification when it is a breaking-change notice.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N $l The recipient's language.
	 *
	 * @return INotification|null The rendered notification, or null when it is another subject.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	#[\Override]
	public function render(INotification $notification, IL10N $l): ?INotification {
		if ($notification->getSubject() !== 'schema_breaking_change') {
			return null;
		}

		$parameters = $notification->getSubjectParameters();
		$schema = (string)($parameters['schema'] ?? '');
		$version = (string)($parameters['version'] ?? '');

		$notification->setParsedSubject($l->t('Schema "%1$s" changed in a way that can break your use of it (version %2$s)', [$schema, $version]));
		$note = trim((string)($parameters['note'] ?? ''));
		$notification->setParsedMessage(self::breakingChangeMessage(l: $l, schema: $schema, version: $version, note: $note));
		$this->withAppIcon(notification: $notification);
		$this->linkToChangelog(notification: $notification, l: $l, schemaId: (int)($parameters['schemaId'] ?? 0));

		return $notification;
	}//end render()

	/**
	 * The message of a breaking-change notice, with the administrator's note when there is one.
	 *
	 * @param IL10N $l The language of the recipient.
	 * @param string $schema The schema's name.
	 * @param string $version The version the change was applied as.
	 * @param string $note The administrator's note, '' when none.
	 *
	 * @return string The message.
	 */
	private static function breakingChangeMessage(IL10N $l, string $schema, string $version, string $note): string {
		$message = $l->t('A breaking change to schema "%1$s" was applied as version %2$s. Check the changelog before your next call.', [$schema, $version]);
		if ($note !== '') {
			$message .= ' ' . $l->t('Note from the administrator: %s', [$note]);
		}

		return $message;
	}//end breakingChangeMessage()

	/**
	 * Link the notice, and its primary action, to the schema's changelog.
	 *
	 * @param INotification $notification The notification being rendered.
	 * @param IL10N $l The language of the recipient.
	 * @param int $schemaId The schema's id.
	 *
	 * @return void
	 */
	private function linkToChangelog(INotification $notification, IL10N $l, int $schemaId): void {
		$changelog = $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'openregister.schemaMigration.changelog',
			arguments: ['id' => $schemaId]
		);
		$notification->setLink($changelog);
		$notification->addParsedAction(
			$this->primaryAction(notification: $notification, label: $l->t('Open changelog'))->setLink(link: $changelog, requestType: IAction::TYPE_WEB)
		);
	}//end linkToChangelog()
}//end class
