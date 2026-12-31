<?php

/**
 * Unit tests for PersonalStateExport.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PersonalViewsInterface;
use OCA\OpenRegister\Service\UserMigration\PersonalStateExport;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PersonalStateStores;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The export names every register and schema by its portable reference.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateStores::class)]
final class PersonalStateExportTest extends TestCase {

	/**
	 * An export over register 3 ("zaken") and schema 9 ("zaak").
	 *
	 * @param PersonalStateReader $reader The reader to export from.
	 * @param array               $follows The user's watches.
	 * @param array               $views   The user's views, as the view store reads them.
	 *
	 * @return PersonalStateExport
	 */
	private function export(PersonalStateReader $reader, array $follows=[], array $views=[]): PersonalStateExport {
		$slugs = [RegisterReferences::REGISTER => ['3' => 'zaken'], RegisterReferences::SCHEMA => ['9' => 'zaak']];
		$references = $this->createMock(RegisterReferences::class);
		$references->method('portable')->willReturnCallback(
			static fn (string $kind, string|int $reference): string => ($slugs[$kind][(string)$reference] ?? (string)$reference)
		);
		$watchers = $this->createMock(ObjectFollowsInterface::class);
		$watchers->method('followsOf')->with('alice')->willReturn($follows);

		$owned = $this->createMock(PersonalViewsInterface::class);
		$owned->method('ownedBy')->with('alice')->willReturn($views);

		return new PersonalStateExport(stores: new PersonalStateStores(reader: $reader, references: $references, follows: $watchers, views: $owned));
	}//end export()

	/**
	 * A view's query references, a watch and a timeline entry are written by slug.
	 *
	 * @return void
	 */
	public function testRegistersAndSchemasAreWrittenBySlug(): void {
		$view = ['name' => 'Open zaken', 'description' => null, 'isDefault' => false, 'query' => ['registers' => [3], 'schemas' => ['9', 'unknown'], 'term' => 'x'], 'presentation' => null];
		$reader = $this->createMock(PersonalStateReader::class);
		$reader->method('feedTokens')->willReturn([]);
		$reader->method('timelineEntries')->willReturn(
			[['objectUuid' => 'o-1', 'register' => 3, 'schema' => 9, 'kind' => 'note', 'visibility' => 'private', 'message' => 'm', 'created' => new DateTimeImmutable('2026-12-01T10:00:00+00:00')]]
		);
		$reader->method('notes')->willReturn([]);
		$reader->method('recents')->willReturn([]);
		$reader->method('notificationPreferences')->willReturn([]);

		$items = $this->export(reader: $reader, follows: [['objectUuid' => 'o-2', 'register' => 3, 'schema' => 9, 'notify' => false]], views: [$view])->collect(uid: 'alice');

		$this->assertSame(['registers' => ['zaken'], 'schemas' => ['zaak', 'unknown'], 'term' => 'x'], $items['views'][0]['query']);
		$this->assertSame(['objectUuid' => 'o-2', 'register' => 'zaken', 'schema' => 'zaak', 'notify' => false], $items['watches'][0]);
		$this->assertSame('zaken', $items['timelineEntries'][0]['register']);
		$this->assertSame('2026-12-01T10:00:00+00:00', $items['timelineEntries'][0]['createdAt']);
	}//end testRegistersAndSchemasAreWrittenBySlug()

	/**
	 * A schema-scoped feed token names its schema by slug; its moments are ATOM or null.
	 *
	 * @return void
	 */
	public function testASchemaFeedTokenIsScopedBySlug(): void {
		$reader = $this->createMock(PersonalStateReader::class);
		$reader->method('feedTokens')->willReturn(
			[['label' => 'Agenda', 'scopeType' => 'schema', 'scopeId' => '9', 'createdAt' => new DateTimeImmutable('2026-12-02T08:00:00+00:00'), 'expiresAt' => null, 'revokedAt' => null, 'lastReadAt' => null]]
		);
		$reader->method('timelineEntries')->willReturn([]);
		$reader->method('notes')->willReturn([]);
		$reader->method('recents')->willReturn([]);
		$reader->method('notificationPreferences')->willReturn([]);

		$token = $this->export(reader: $reader)->collect(uid: 'alice')['feedTokens'][0];

		$this->assertSame('zaak', $token['scopeId']);
		$this->assertSame('2026-12-02T08:00:00+00:00', $token['createdAt']);
		$this->assertNull($token['expiresAt']);
	}//end testASchemaFeedTokenIsScopedBySlug()
}//end class
