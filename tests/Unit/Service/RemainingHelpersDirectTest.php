<?php

/**
 * Copies, URLs, catalogue entries and the pressure meter's outcome reader, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Doctrine\DBAL\Driver\Exception as DriverExceptionInterface;
use Doctrine\DBAL\Exception\DriverException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Service\FieldDecryptionScope;
use OCA\OpenRegister\Service\Gdpr\ProcessingCatalogueSeeder;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\PollDraft;
use OCA\OpenRegister\Service\Resilience\DatabasePressureMeter;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * PollDraft::ownedBy, FieldDecryptionScope::forProperty, JsonLdContextService::getSchemaContextUrl,
 * ProcessingCatalogueSeeder::entries and DatabasePressureMeter::recordOutcome.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class RemainingHelpersDirectTest extends TestCase {
	public function testOwnedByIsACopyThatLeavesTheDraftAlone(): void {
		$draft = new PollDraft('Lunch', 'Waar?');

		$owned = $draft->ownedBy('anna', 1700000000);

		$this->assertNotSame($draft, $owned);
		$this->assertSame(['anna', 1700000000, 'Lunch'], [$owned->owner(), $owned->created(), $owned->title]);
		$this->assertSame(['', 0], [$draft->owner(), $draft->created()]);
	}

	public function testForPropertyIsACopyNamingTheProperty(): void {
		$scope = new FieldDecryptionScope(new Schema(), true);

		$named = $scope->forProperty('bsn');

		$this->assertNotSame($scope, $named);
		$this->assertSame(['bsn', true], [$named->property(), $named->throwOnFailure]);
		$this->assertSame($scope->schema, $named->schema);
		$this->assertSame('', $scope->property());
	}

	public function testTheSchemaContextUrlNamesRegisterAndSchemaBySlugElseUuidElseId(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $params): string => $route.'?'.http_build_query($params)
		);
		$service = new JsonLdContextService($urls);

		$register = new Register();
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setUuid('s-uuid');
		$this->assertSame('openregister.contexts.schema?register=zaken&schema=s-uuid', $service->getSchemaContextUrl($register, $schema));

		$bare = new Schema();
		$bare->setId(9);
		$this->assertSame('openregister.contexts.schema?register=zaken&schema=9', $service->getSchemaContextUrl($register, $bare));
	}

	public function testCatalogueEntriesComeFromRegistersAndSchemasFirstCodeWins(): void {
		$seeder = new ProcessingCatalogueSeeder($this->createMock(VerwerkingsactiviteitMapperInterface::class), new NullLogger());
		$key = ProcessingCatalogueSeeder::ANNOTATION;

		$entries = $seeder->entries(['components' => [
			'registers' => [
				[$key => ['code' => ' P1 ', 'name' => 'Zaakbehandeling']],
				['configuration' => [$key => ['activities' => [['code' => 'P2', 'name' => 'Archivering'], ['code' => '', 'name' => 'leeg'], 'junk']]]],
				'not a component',
			],
			'schemas' => [
				[$key => ['code' => 'P1', 'name' => 'Tweede P1']],
				[$key => ['activities' => [['code' => 'P3', 'name' => 'Klachten']], 'code' => 'P4', 'name' => 'Blok zelf']],
				['other' => true],
			],
		]]);

		$this->assertSame(['P1', 'P2', 'P3', 'P4'], array_keys($entries));
		$this->assertSame('Zaakbehandeling', $entries['P1']['name']);
		$this->assertSame('Blok zelf', $entries['P4']['name']);
	}

	public function testNoComponentsMeansNoEntries(): void {
		$seeder = new ProcessingCatalogueSeeder($this->createMock(VerwerkingsactiviteitMapperInterface::class), new NullLogger());

		$this->assertSame([], $seeder->entries([]));
		$this->assertSame([], $seeder->entries(['components' => ['registers' => 'none', 'schemas' => null]]));
	}

	/**
	 * A meter whose recording is captured.
	 *
	 * @param list<array{0: float, 1: bool}> $recorded
	 */
	private function meter(array &$recorded): DatabasePressureMeter {
		$meter = $this->getMockBuilder(DatabasePressureMeter::class)->disableOriginalConstructor()->onlyMethods(['record'])->getMock();
		$meter->method('record')->willReturnCallback(static function (float $seconds, bool $databaseError) use (&$recorded): void {
			$recorded[] = [$seconds, $databaseError];
		});
		return $meter;
	}

	public function testAnOutcomeCountsAsADatabaseErrorOnlyWithADriverFailureInItsChain(): void {
		$recorded = [];
		$meter = $this->meter($recorded);
		$driver = new DriverException($this->createMock(DriverExceptionInterface::class), null);

		$meter->recordOutcome(0.2, null);
		$meter->recordOutcome(0.3, new RuntimeException('validation'));
		$meter->recordOutcome(0.4, $driver);
		$meter->recordOutcome(0.5, new RuntimeException('wrapped', 0, new RuntimeException('middle', 0, $driver)));

		$this->assertSame([[0.2, false], [0.3, false], [0.4, true], [0.5, true]], $recorded);
	}
}
