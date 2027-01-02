<?php

/**
 * One breaking-change notice: the schema, the changelog entry and the administrator's note.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use DateTime;
use OCP\Notification\INotification;

/**
 * What every recipient of one breaking change is told: the same object and subject parameters.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */
final class SchemaChangeNoticeMessage {

	/**
	 * Constructor.
	 *
	 * @param Schema          $schema The changed schema.
	 * @param SchemaChangelog $entry  The changelog entry.
	 * @param string|null     $note   The administrator's note.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly SchemaChangelog $entry,
		public readonly ?string $note,
	) {
	}//end __construct()

	/**
	 * The notification object id: the changelog entry.
	 *
	 * @return string The changelog entry's id.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function objectId(): string {
		return (string)$this->entry->getId();
	}//end objectId()

	/**
	 * The subject parameters: schema id and name, version and note.
	 *
	 * @return array{schemaId: int, schema: string, version: string, note: string} The parameters.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function parameters(): array {
		return [
			'schemaId' => (int)$this->schema->getId(),
			'schema' => (string)($this->schema->getTitle() ?? $this->schema->getSlug() ?? $this->schema->getId()),
			'version' => (string)($this->entry->getVersion() ?? ''),
			'note' => (string)($this->note ?? ''),
		];
	}//end parameters()

	/**
	 * Fill a fresh notification with this message for one recipient.
	 *
	 * @param INotification $notification A notification from the notification manager.
	 * @param string        $uid          The recipient.
	 * @param string        $subject      The notification subject.
	 *
	 * @return INotification The notification, ready to send.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function addressedTo(INotification $notification, string $uid, string $subject): INotification {
		$notification->setApp('openregister')
			->setUser($uid)
			->setDateTime(new DateTime())
			->setObject('schema_changelog', $this->objectId())
			->setSubject($subject, $this->parameters());

		return $notification;
	}//end addressedTo()
}//end class
