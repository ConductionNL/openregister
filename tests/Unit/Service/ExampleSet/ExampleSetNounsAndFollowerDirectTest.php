<?php

/**
 * Direct tests for the example-set methods no unit test called by name: the row kinds' nouns,
 * the record's fingerprint of an access-link address, the replaced-object check and the merged writers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class ExampleSetNounsAndFollowerDirectTest extends TestCase {

	public function testEachRowKindNamesItsRowInRefusals(): void {
		$container = $this->createMock(ContainerInterface::class);

		$this->assertSame('audit entry', (new ExampleSetAuditEntries($container))->noun());
		$this->assertSame('archival setting', (new ExampleSetArchival($this->createMock(IAppConfig::class)))->noun());
		$this->assertSame('watcher', (new ExampleSetWatchers($container))->noun());
		$this->assertSame('email link', (new ExampleSetEmailLinks($container))->noun());
		$this->assertSame('collectives page', (new ExampleSetCollectivesPages($container))->noun());
	}

	public function testAnAccessLinkAddressIsRecordedAsItsFingerprint(): void {
		$change = ['set' => ['link' => '{{ accessLink:intake.url }}', 'title' => 'Intake']];

		$recorded = (new ExampleSetWrittenValue())->recorded($change, ['path' => 'link', 'new' => 'https://x.test/s/secret']);

		$this->assertSame('example-set-secret:sha256:'.hash('sha256', 'https://x.test/s/secret'), $recorded);
	}

	public function testAnyOtherWrittenValueIsRecordedAsItIs(): void {
		$written = new ExampleSetWrittenValue();
		$change  = ['set' => ['link' => '{{accessLink:intake.token}}', 'title' => 'Intake', 'count' => '{{accessLink:a.url}}']];

		$this->assertSame('https://x.test', $written->recorded($change, ['path' => 'link', 'new' => 'https://x.test']));
		$this->assertSame('Intake', $written->recorded($change, ['path' => 'title', 'new' => 'Intake']));
		$this->assertSame(3, $written->recorded($change, ['path' => 'count', 'new' => 3]));
		$this->assertSame('v', $written->recorded($change, ['path' => 'undeclared', 'new' => 'v']));
	}

	public function testReplacedWhenTheChangeNowFindsAnotherObject(): void {
		$follower = $this->follower(withStore: true);

		$this->assertTrue($follower->replaced(['id' => 'c-1'], ['refusal' => '', 'row' => ['@self' => ['id' => 'c-2']]]));
		$this->assertFalse($follower->replaced(['id' => 'c-1'], ['refusal' => '', 'row' => ['@self' => ['id' => 'c-1']]]));
		$this->assertFalse($follower->replaced(['id' => 'c-1'], ['refusal' => '', 'row' => []]), 'a row without id is not another object');
	}

	public function testNotReplacedWithoutStoreRefusalFreeResolveOrRecordedId(): void {
		$resolved = ['refusal' => '', 'row' => ['id' => 'c-2']];

		$this->assertFalse($this->follower(withStore: false)->replaced(['id' => 'c-1'], $resolved));
		$this->assertFalse($this->follower(withStore: true)->replaced(['id' => 'c-1'], ['refusal' => 'no object'] + $resolved));
		$this->assertFalse($this->follower(withStore: true)->replaced(['id' => ''], $resolved));
		$this->assertFalse($this->follower(withStore: true)->replaced([], $resolved));
	}

	public function testWritersMergeTheAppAndHistoryKinds(): void {
		$pages    = new ExampleSetCollectivesPages($this->createMock(ContainerInterface::class));
		$archival = new ExampleSetArchival($this->createMock(IAppConfig::class));

		$writers = (new ExampleSetAppAndHistoryRowKinds(
			new ExampleSetAppRowKinds(collectivesPages: $pages),
			new ExampleSetHistoryRowKinds(archival: $archival)
		))->writers();

		$this->assertSame(
			['deckCards', 'appointments', 'collectivesPages', 'talkConversations', 'exportRuns', 'archival', 'auditEntries', 'timelineEntries'],
			array_keys($writers)
		);
		$this->assertSame($pages, $writers['collectivesPages']);
		$this->assertSame($archival, $writers['archival']);
		$this->assertNull($writers['deckCards']);
	}

	private function follower(bool $withStore): ExampleSetChangeFollower {
		$store = null;
		if ($withStore === true) {
			$store = new ExampleSetStore($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class));
		}

		return new ExampleSetChangeFollower(
			new ExampleSetPaths(),
			$this->createMock(ExampleSetChangeFields::class),
			new ExampleSetWrittenValue(),
			$store
		);
	}
}
