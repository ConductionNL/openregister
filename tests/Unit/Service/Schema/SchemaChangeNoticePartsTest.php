<?php

/**
 * The message SchemaChangeNoticeService sends.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Service\Schema\SchemaChangeNoticeMessage;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The message names the entry and states schema, version and note.
 */
#[CoversClass(SchemaChangeNoticeMessage::class)]
#[UsesClass(Schema::class)]
#[UsesClass(SchemaChangelog::class)]
final class SchemaChangeNoticePartsTest extends TestCase {
	public function testTheMessageStatesTheSchemaVersionAndNote(): void {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('melding');
		$schema->setTitle('Melding');
		$entry = new SchemaChangelog();
		$entry->setId(7);
		$entry->setVersion('2.0.0');

		$message = new SchemaChangeNoticeMessage(schema: $schema, entry: $entry, note: 'Use omschrijving');

		self::assertSame('7', $message->objectId());
		self::assertSame(
			['schemaId' => 12, 'schema' => 'Melding', 'version' => '2.0.0', 'note' => 'Use omschrijving'],
			$message->parameters()
		);
	}

	public function testWithoutTitleVersionOrNoteTheMessageFallsBack(): void {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('melding');
		$entry = new SchemaChangelog();
		$entry->setId(7);

		$parameters = (new SchemaChangeNoticeMessage(schema: $schema, entry: $entry, note: null))->parameters();

		self::assertSame(['schemaId' => 12, 'schema' => 'melding', 'version' => '', 'note' => ''], $parameters);
	}

	public function testTheMessageFillsANotificationForOneRecipient(): void {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setTitle('Melding');
		$entry = new SchemaChangelog();
		$entry->setId(7);
		$entry->setVersion('2.0.0');
		$message = new SchemaChangeNoticeMessage(schema: $schema, entry: $entry, note: 'Use omschrijving');

		$notification = $this->createMock(INotification::class);
		$notification->expects(self::once())->method('setApp')->with('openregister')->willReturnSelf();
		$notification->expects(self::once())->method('setUser')->with('alice')->willReturnSelf();
		$notification->expects(self::once())->method('setDateTime')->willReturnSelf();
		$notification->expects(self::once())->method('setObject')->with('schema_changelog', '7')->willReturnSelf();
		$notification->expects(self::once())->method('setSubject')
			->with('schema_breaking_change', ['schemaId' => 12, 'schema' => 'Melding', 'version' => '2.0.0', 'note' => 'Use omschrijving'])
			->willReturnSelf();

		self::assertSame($notification, $message->addressedTo(notification: $notification, uid: 'alice', subject: 'schema_breaking_change'));
	}
}
