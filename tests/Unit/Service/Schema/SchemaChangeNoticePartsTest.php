<?php

/**
 * The bundles SchemaChangeNoticeService takes and the message it sends.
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Db\SchemaFollowerMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RouteCallersInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Schema\SchemaChangeNoticeMessage;
use OCA\OpenRegister\Service\Schema\SchemaChangeNoticeServices;
use OCA\OpenRegister\Service\Schema\SchemaNoticeAccess;
use OCA\OpenRegister\Service\Schema\SchemaNoticeAudience;
use OCA\OpenRegister\Service\Schema\SchemaNoticeDelivery;
use OCA\OpenRegister\Service\Schema\SchemaNoticeLookup;
use OCP\BackgroundJob\IJobList;
use OCP\IUserManager;
use OCP\Notification\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundles carry what they are given; the message names the entry and states schema, version and note.
 */
#[CoversClass(SchemaChangeNoticeServices::class)]
#[CoversClass(SchemaNoticeAudience::class)]
#[CoversClass(SchemaNoticeAccess::class)]
#[CoversClass(SchemaNoticeDelivery::class)]
#[CoversClass(SchemaChangeNoticeMessage::class)]
final class SchemaChangeNoticePartsTest extends TestCase {
	public function testTheBundlesCarryTheirServices(): void {
		$audience = new SchemaNoticeAudience(
			callers: $callers = $this->createMock(RouteCallersInterface::class),
			followers: $followers = $this->createMock(SchemaFollowerMapper::class)
		);
		$access   = new SchemaNoticeAccess(
			permissions: $permissions = $this->createMock(PermissionCheckInterface::class),
			users: $users = $this->createMock(IUserManager::class)
		);
		$delivery = new SchemaNoticeDelivery(
			changelog: $changelog = $this->createMock(SchemaChangelogMapperInterface::class),
			notifications: $notifications = $this->createMock(IManager::class),
			jobs: $jobs = $this->createMock(IJobList::class)
		);
		$lookup   = new SchemaNoticeLookup(schemas: $this->createMock(SchemaMapperInterface::class), registers: $this->createMock(RegisterMapperInterface::class));

		$services = new SchemaChangeNoticeServices(audience: $audience, access: $access, lookup: $lookup, delivery: $delivery);

		self::assertSame([$callers, $followers], [$services->audience->callers, $services->audience->followers]);
		self::assertSame([$permissions, $users], [$services->access->permissions, $services->access->users]);
		self::assertSame([$changelog, $notifications, $jobs], [$services->delivery->changelog, $services->delivery->notifications, $services->delivery->jobs]);
		self::assertSame($lookup, $services->lookup);
	}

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
}
