<?php

/**
 * Every constructor pair of a repair step hands the step exactly what it was built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStoreInterface;
use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OnDiskSchedulesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Repair\Support\CalendarTimeZoneSources;
use OCA\OpenRegister\Repair\Support\DeclaredJobSources;
use OCA\OpenRegister\Repair\Support\FederationShareLifetimeStore;
use OCA\OpenRegister\Repair\Support\FlowTimerTables;
use OCA\OpenRegister\Repair\Support\OrganisationAdoptionStore;
use OCA\OpenRegister\Repair\Support\OrganisationlessRowTargets;
use OCA\OpenRegister\Repair\Support\RegisterFlowStores;
use OCA\OpenRegister\Repair\Support\RepairStore;
use OCA\OpenRegister\Repair\Support\ScheduleSources;
use OCA\OpenRegister\Repair\Support\SpecialRightsStore;
use OCA\OpenRegister\Repair\Support\UniqueUuidIndexTargets;
use OCA\OpenRegister\Service\Object\UniqueUuidIndex;
use OCA\OpenRegister\Service\Organisation\OrganisationlessRowAdoption;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @covers \OCA\OpenRegister\Repair\Support\CalendarTimeZoneSources
 * @covers \OCA\OpenRegister\Repair\Support\DeclaredJobSources
 * @covers \OCA\OpenRegister\Repair\Support\OrganisationAdoptionStore
 * @covers \OCA\OpenRegister\Repair\Support\RepairStore
 * @covers \OCA\OpenRegister\Repair\Support\FlowTimerTables
 * @covers \OCA\OpenRegister\Repair\Support\UniqueUuidIndexTargets
 * @covers \OCA\OpenRegister\Repair\Support\OrganisationlessRowTargets
 * @covers \OCA\OpenRegister\Repair\Support\FederationShareLifetimeStore
 * @covers \OCA\OpenRegister\Repair\Support\SpecialRightsStore
 * @covers \OCA\OpenRegister\Repair\Support\ScheduleSources
 * @covers \OCA\OpenRegister\Repair\Support\RegisterFlowStores
 */
final class RepairStepPairsTest extends TestCase {

	/**
	 * Each pair class with its two properties and their types.
	 *
	 * @return array<string, array{0: class-string, 1: array<string, class-string>}>
	 */
	public static function pairs(): array {
		return [
			'OrganisationAdoptionStore' => [OrganisationAdoptionStore::class, ['db' => IDBConnection::class, 'config' => IAppConfig::class]],
			'RepairStore' => [RepairStore::class, ['db' => IDBConnection::class, 'config' => IAppConfig::class]],
			'CalendarTimeZoneSources' => [CalendarTimeZoneSources::class, ['objects' => ObjectOperationsInterface::class, 'config' => IConfig::class]],
			'DeclaredJobSources' => [DeclaredJobSources::class, ['jobList' => IJobList::class, 'container' => ContainerInterface::class]],
			'FlowTimerTables' => [FlowTimerTables::class, ['timers' => FlowTimerMapperInterface::class, 'tasks' => TaskMapperInterface::class]],
			'UniqueUuidIndexTargets' => [UniqueUuidIndexTargets::class, ['selection' => MagicTableSelection::class, 'index' => UniqueUuidIndex::class]],
			'OrganisationlessRowTargets' => [OrganisationlessRowTargets::class, ['selection' => MagicTableSelection::class, 'adoption' => OrganisationlessRowAdoption::class]],
			'FederationShareLifetimeStore' => [FederationShareLifetimeStore::class, ['db' => IDBConnection::class, 'lifetime' => FederationShareLifetimeInterface::class]],
			'SpecialRightsStore' => [SpecialRightsStore::class, ['specialRights' => OrganisationSpecialRightsInterface::class, 'appConfig' => IAppConfig::class]],
			'ScheduleSources' => [ScheduleSources::class, ['manifests' => OnDiskSchedulesInterface::class, 'flows' => ScheduleFlowStoreInterface::class]],
			'RegisterFlowStores' => [RegisterFlowStores::class, ['flowMapper' => FlowMapperInterface::class, 'objectService' => ObjectOperationsInterface::class]],
		];
	}//end pairs()

	/**
	 * A pair carries the two objects it was given, under their own names, and cannot be repointed.
	 *
	 * @param class-string                $class The pair class.
	 * @param array<string, class-string> $props Property name to type.
	 *
	 * @dataProvider pairs
	 *
	 * @return void
	 */
	public function testAPairCarriesWhatItWasGiven(string $class, array $props): void {
		$given = [];
		foreach ($props as $name => $type) {
			$given[$name] = $this->createMock($type);
		}

		$pair = new $class(...$given);

		foreach ($given as $name => $object) {
			self::assertSame($object, $pair->$name);
		}

		$this->expectException(\Error::class);
		$first = array_key_first($given);
		$pair->$first = $this->createMock($props[$first]);
	}//end testAPairCarriesWhatItWasGiven()
}//end class
