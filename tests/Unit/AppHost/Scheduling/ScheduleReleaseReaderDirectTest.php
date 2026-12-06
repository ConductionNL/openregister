<?php

/**
 * Direct tests of ScheduleReleaseReader::releaseOf and releaseOfDeleted.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

use OCA\OpenRegister\AppHost\Scheduling\ApplicationRegister;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleReleaseReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which save of an application or version is a publish, and what it publishes.
 */
class ScheduleReleaseReaderDirectTest extends TestCase {

	/**
	 * The schema each stored object uuid belongs to.
	 *
	 * @var array<string, string>
	 */
	private array $schemaOf = [];

	/**
	 * The objects the reader can load, by uuid.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $stored = [];

	/**
	 * Whether loading throws.
	 *
	 * @var bool
	 */
	private bool $loadFails = false;

	/**
	 * The applications register slug, or null when it is not installed.
	 *
	 * @var string|null
	 */
	private ?string $registerSlug = 'buildiq';

	/**
	 * The reader over the fields above, with $uid signed in.
	 *
	 * @param string|null $uid The signed-in user, or null.
	 *
	 * @return ScheduleReleaseReader The reader.
	 */
	private function reader(?string $uid = 'ines'): ScheduleReleaseReader {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id): ?ObjectEntity {
				if ($this->loadFails === true) {
					throw new RuntimeException('store down');
				}

				return ($this->stored[(string) $id] ?? null);
			}
		);

		$register = $this->createMock(ApplicationRegister::class);
		$register->method('slug')->willReturnCallback(fn (): ?string => $this->registerSlug);
		$register->method('holds')->willReturnCallback(
			fn (ObjectEntity $object, string $schema): bool => ($this->schemaOf[(string) $object->getUuid()] ?? null) === $schema
		);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ScheduleReleaseReader($objects, $register, $session);
	}//end reader()

	/**
	 * An object of the given schema, stored so the reader can load it.
	 *
	 * @param string               $uuid   The uuid.
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $data   The data.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid, string $schema, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		$this->schemaOf[$uuid] = $schema;
		$this->stored[$uuid]   = $object;

		return $object;
	}//end object()

	/**
	 * A version of app-1 with the given schedules, its manifest stored as JSON text.
	 *
	 * @param string            $uuid      The version uuid.
	 * @param array<int, mixed> $schedules The schedules.
	 * @param string            $app       The application it belongs to.
	 *
	 * @return ObjectEntity The version.
	 */
	private function version(string $uuid, array $schedules, string $app = 'app-1'): ObjectEntity {
		return $this->object(
			uuid: $uuid,
			schema: 'applicationVersion',
			data: ['application' => $app, 'manifest' => json_encode(['schedules' => $schedules])]
		);
	}//end version()

	/**
	 * Putting a version in production publishes its decoded manifest, by whoever is signed in.
	 *
	 * @return void
	 */
	public function testPuttingAVersionInProductionPublishesItsManifest(): void {
		$this->version(uuid: 'v-1', schedules: [['id' => 'nightly']]);
		$before = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'draft']);
		$after  = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-1']);

		$release = $this->reader()->releaseOf(object: $after, before: $before);

		$this->assertNotNull($release);
		$this->assertSame($after, $release->application);
		$this->assertSame(['schedules' => [['id' => 'nightly']]], $release->manifest);
		$this->assertSame('ines', $release->publisher);
		$this->assertNull($release->refusal);
	}//end testPuttingAVersionInProductionPublishesItsManifest()

	/**
	 * Taking production back to draft publishes nothing in production.
	 *
	 * @return void
	 */
	public function testBackToDraftPublishesAnEmptyManifest(): void {
		$before = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-1']);
		$after  = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'draft']);

		$release = $this->reader(uid: null)->releaseOf(object: $after, before: $before);

		$this->assertNotNull($release);
		$this->assertSame([], $release->manifest);
		$this->assertNull($release->publisher, 'Nobody signed in is no publisher.');
		$this->assertNull($release->refusal);
	}//end testBackToDraftPublishesAnEmptyManifest()

	/**
	 * A production version of another application is refused before anything is applied.
	 *
	 * @return void
	 */
	public function testAVersionOfAnotherApplicationIsRefused(): void {
		$this->version(uuid: 'v-9', schedules: [], app: 'app-2');
		$after = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-9']);

		$release = $this->reader()->releaseOf(object: $after, before: null);

		$this->assertNotNull($release);
		$this->assertSame([], $release->manifest);
		$this->assertStringContainsString('another application', (string) $release->refusal);
	}//end testAVersionOfAnotherApplicationIsRefused()

	/**
	 * A production version that cannot be loaded is refused, not published empty.
	 *
	 * @return void
	 */
	public function testAnUnreadableVersionIsRefused(): void {
		$this->version(uuid: 'v-1', schedules: []);
		$after = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-1']);
		$this->loadFails = true;

		$this->assertStringContainsString('cannot be read', (string) $this->reader()->releaseOf(object: $after, before: null)?->refusal);

		$this->loadFails    = false;
		$this->registerSlug = null;
		$this->assertStringContainsString('cannot be read', (string) $this->reader()->releaseOf(object: $after, before: null)?->refusal);
	}//end testAnUnreadableVersionIsRefused()

	/**
	 * A production change on an object outside the applications schema is no publish.
	 *
	 * @return void
	 */
	public function testAProductionChangeOutsideTheApplicationSchemaIsNoPublish(): void {
		$after = $this->object(uuid: 'other-1', schema: 'case', data: ['productionVersion' => 'v-1']);

		$this->assertNull($this->reader()->releaseOf(object: $after, before: null));
	}//end testAProductionChangeOutsideTheApplicationSchemaIsNoPublish()

	/**
	 * Changing the schedules of the version in production republishes the application.
	 *
	 * @return void
	 */
	public function testChangingTheSchedulesOfTheProductionVersionRepublishes(): void {
		$application = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-1']);
		$before      = clone $this->version(uuid: 'v-1', schedules: [['id' => 'nightly']]);
		$after       = $this->version(uuid: 'v-1', schedules: [['id' => 'hourly']]);

		$release = $this->reader()->releaseOf(object: $after, before: $before);

		$this->assertNotNull($release);
		$this->assertSame($application, $release->application);
		$this->assertSame(['schedules' => [['id' => 'hourly']]], $release->manifest);
	}//end testChangingTheSchedulesOfTheProductionVersionRepublishes()

	/**
	 * A version is no publish when it is not in production, is new, or kept its schedules.
	 *
	 * @return void
	 */
	public function testAVersionOutsideProductionOrUnchangedIsNoPublish(): void {
		$this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-2']);
		$before = clone $this->version(uuid: 'v-1', schedules: [['id' => 'nightly']]);
		$after  = $this->version(uuid: 'v-1', schedules: [['id' => 'hourly']]);
		$this->assertNull($this->reader()->releaseOf(object: $after, before: $before), 'not in production');

		$this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-1']);
		$this->assertNull($this->reader()->releaseOf(object: $after, before: null), 'a new version publishes nothing yet');
		$this->assertNull($this->reader()->releaseOf(object: $after, before: clone $after), 'schedules unchanged');
	}//end testAVersionOutsideProductionOrUnchangedIsNoPublish()

	/**
	 * Deleting an application in production unpublishes it; anything else is no publish.
	 *
	 * @return void
	 */
	public function testDeletingAnApplicationInProductionUnpublishesIt(): void {
		$live = $this->object(uuid: 'app-1', schema: 'application', data: ['productionVersion' => 'v-1']);
		$release = $this->reader()->releaseOfDeleted(object: $live);
		$this->assertNotNull($release);
		$this->assertSame([], $release->manifest);
		$this->assertNull($release->publisher);

		$draft = $this->object(uuid: 'app-2', schema: 'application', data: ['productionVersion' => 'draft']);
		$this->assertNull($this->reader()->releaseOfDeleted(object: $draft));

		$other = $this->object(uuid: 'case-1', schema: 'case', data: ['productionVersion' => 'v-1']);
		$this->assertNull($this->reader()->releaseOfDeleted(object: $other));
	}//end testDeletingAnApplicationInProductionUnpublishesIt()
}//end class
