<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: GitHubSearchRun::termFor (topic
 * first, the user query appended), StoreActionCheck::leafClass (the leaf
 * app's action-auth class from its id), WrittenEntry (uuid and the
 * reference source of a written timeline entry) and MapOverview::widgetId.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Store\Source\GitHubSearchRun;
use OCA\OpenRegister\AppHost\Store\StoreActionCheck;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry;
use OCA\OpenRegister\Search\Service\MapMarkerSource;
use OCA\OpenRegister\Search\Service\MapOverview;
use OCP\Http\Client\IClient;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppHost\Store\Source\GitHubSearchRun::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Store\StoreActionCheck::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\MapOverview::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\TimelineEntry::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\ReferenceSource::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\MapMarkerSource::class)]
final class StoreAndTimelineSmallObjectsTest extends TestCase {

	public function testASearchTermLeadsWithTheTopic(): void {
		$client = $this->createMock(IClient::class);

		$this->assertSame('topic:nextcloud-app', (new GitHubSearchRun($client, ''))->termFor('nextcloud-app'));
		$this->assertSame('topic:nextcloud-app zaak in:name', (new GitHubSearchRun($client, 'zaak in:name'))->termFor('nextcloud-app'));
	}

	public function testTheLeafActionClassComesFromTheAppId(): void {
		$user = $this->createMock(IUser::class);

		$this->assertSame('OCA\\Dossiq\\Service\\ActionAuthService', (new StoreActionCheck('dossiq', 'install', $user))->leafClass());
		$this->assertSame('OCA\\OpenCatalogi\\Service\\ActionAuthService', (new StoreActionCheck('open-catalogi', 'install', $user))->leafClass());
		$this->assertSame('OCA\\ZaakAfhandelApp\\Service\\ActionAuthService', (new StoreActionCheck('zaak_afhandel--app', 'x', $user))->leafClass());
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	public function testAnAppIdThatCannotBeSplitNamesTheLeafClassWhole(): void {
		$user = $this->createMock(IUser::class);

		FunctionShadow::override('preg_split', static fn (array $args, callable $real): false => false);
		$this->assertSame('OCA\\Open-catalogi\\Service\\ActionAuthService', (new StoreActionCheck('open-catalogi', 'install', $user))->leafClass());

		FunctionShadow::override('preg_split', static fn (array $args, callable $real): array => []);
		$this->assertSame('OCA\\Pet_store\\Service\\ActionAuthService', (new StoreActionCheck('pet_store', 'install', $user))->leafClass());
	}

	public function testAWrittenEntryNamesItsReferenceSource(): void {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$entry = new TimelineEntry();
		$entry->setUuid('t-1');
		$written = new WrittenEntry($object, $entry, 'zie besluit B-12');

		$this->assertSame('t-1', $written->uuid());
		$source = $written->referenceSource();
		$this->assertSame(['t-1', 'o-1', 'zie besluit B-12'], [$source->entryUuid, $source->sourceUuid, $source->text]);
		$this->assertSame('', (new WrittenEntry(new ObjectEntity(), new TimelineEntry(), ''))->uuid());
	}

	public function testAMapOverviewWidgetId(): void {
		$this->assertSame('maps-overview:meldingen', (new MapOverview('meldingen', new MapMarkerSource('openbare-ruimte', 'melding')))->widgetId());
	}
}
