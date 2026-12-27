<?php

/**
 * Unit test for ObjectIntegrationGuard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectIntegrationGuard;
use OCA\OpenRegister\Controller\Support\ObjectIntegrationRoute;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

/**
 * The guard answers 404 for an object the caller cannot read, 403 for a write
 * without the update right, and keys provider calls on the resolved uuid.
 */
final class ObjectIntegrationGuardTest extends TestCase {

	private function objects(?ObjectEntity $object, ?Schema $schema = new Schema()): ObjectOperationsInterface {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObject')->willReturn($object);
		$objects->method('getCurrentSchemaEntity')->willReturn($schema);
		$objects->method('getSchema')->willReturn(7);
		return $objects;
	}//end objects()

	private function object(string $uuid, string $owner = 'anna'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		return $object;
	}//end object()

	private function permissions(bool $mayUpdate, array &$asked = []): ObjectAccessInterface {
		$permissions = $this->createMock(ObjectAccessInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($mayUpdate, &$asked): bool {
				$asked[] = $ask;
				return $mayUpdate;
			}
		);
		return $permissions;
	}//end permissions()

	private function guard(ObjectOperationsInterface $objects, bool $mayUpdate = true, ?SchemaMapperInterface $schemas = null): ObjectIntegrationGuard {
		return new ObjectIntegrationGuard(
			objectService: $objects,
			schemaMapper: $schemas ?? $this->createMock(SchemaMapperInterface::class),
			permissions: $this->permissions(mayUpdate: $mayUpdate)
		);
	}//end guard()

	public function testAccessAllowsAReadableObjectAndRemembersIt(): void {
		$object = $this->object('o-uuid');
		$guard = $this->guard($this->objects($object));

		$this->assertNull($guard->access(new ObjectLinkRoute(register: 'r', schema: 's', id: 'slug')));
		$this->assertSame($object, $guard->object());
	}//end testAccessAllowsAReadableObjectAndRemembersIt()

	public function testAccessRefusesAnUnreadableObjectWith404(): void {
		$guard = $this->guard($this->objects(null));

		$denial = $guard->access(new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertNotNull($denial);
		$this->assertSame(Http::STATUS_NOT_FOUND, $denial->getStatus());
		$this->assertNull($guard->object());
	}//end testAccessRefusesAnUnreadableObjectWith404()

	public function testAccessRefusesAMissingObjectWith404InsteadOfThrowing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('setObject')->willThrowException(new DoesNotExistException('Object not found in magic table'));

		$denial = $this->guard($objects)->access(new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $denial?->getStatus());
	}//end testAccessRefusesAMissingObjectWith404InsteadOfThrowing()

	public function testAccessRefusesAnObjectWithoutUuidWith404(): void {
		$denial = $this->guard($this->objects(new ObjectEntity()))->access(new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $denial?->getStatus());
	}//end testAccessRefusesAnObjectWithoutUuidWith404()

	public function testUpdateAllowsACallerWithTheUpdateRight(): void {
		$asked = [];
		$guard = new ObjectIntegrationGuard(
			objectService: $this->objects($this->object('o-uuid', 'anna')),
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			permissions: $this->permissions(true, $asked)
		);

		$this->assertNull($guard->update(new ObjectLinkRoute(register: 'r', schema: 's', id: 'o-uuid')));
		$this->assertCount(1, $asked);
	}//end testUpdateAllowsACallerWithTheUpdateRight()

	public function testUpdateRefusesACallerWithoutTheUpdateRightWith403(): void {
		$denial = $this->guard($this->objects($this->object('o-uuid')), mayUpdate: false)
			->update(new ObjectLinkRoute(register: 'r', schema: 's', id: 'o-uuid'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $denial?->getStatus());
	}//end testUpdateRefusesACallerWithoutTheUpdateRightWith403()

	public function testUpdateRefusesWhenTheSchemaDoesNotResolve(): void {
		$denial = $this->guard($this->objects($this->object('o-uuid'), null))
			->update(new ObjectLinkRoute(register: 'r', schema: 's', id: 'o-uuid'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $denial?->getStatus());
	}//end testUpdateRefusesWhenTheSchemaDoesNotResolve()

	public function testUpdateAnswers404BeforeAskingTheRightForAnUnreadableObject(): void {
		$denial = $this->guard($this->objects(null), mayUpdate: true)
			->update(new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $denial?->getStatus());
	}//end testUpdateAnswers404BeforeAskingTheRightForAnUnreadableObject()

	public function testRefKeysOnTheResolvedUuidNotTheRouteId(): void {
		$guard = $this->guard($this->objects($this->object('o-uuid')));
		$guard->access(new ObjectLinkRoute(register: 'r', schema: 's', id: 'a-slug'));

		$ref = $guard->ref(new ObjectIntegrationRoute(register: 'r', schema: 's', id: 'a-slug', integrationId: 'notes'));

		$this->assertSame(['r', 's', 'o-uuid'], [$ref->register, $ref->schema, $ref->id]);
	}//end testRefKeysOnTheResolvedUuidNotTheRouteId()

	public function testIsObjectSourcedFollowsTheSchemaDeclaration(): void {
		$external = $this->createMock(Schema::class);
		$external->method('getObjectSource')->willReturn(['provider' => 'dbal']);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($external);

		$this->assertTrue($this->guard($this->objects(null), schemas: $schemas)->isObjectSourced(register: 'r', schema: 's'));

		$internal = $this->createMock(Schema::class);
		$internal->method('getObjectSource')->willReturn(null);
		$plain = $this->createMock(SchemaMapperInterface::class);
		$plain->method('find')->willReturn($internal);

		$this->assertFalse($this->guard($this->objects(null), schemas: $plain)->isObjectSourced(register: 'r', schema: 's'));
	}//end testIsObjectSourcedFollowsTheSchemaDeclaration()

	public function testIsObjectSourcedIsFalseWhenTheSchemaDoesNotResolve(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('no schema'));

		$this->assertFalse($this->guard($this->objects(null), schemas: $schemas)->isObjectSourced(register: 'r', schema: 's'));
	}//end testIsObjectSourcedIsFalseWhenTheSchemaDoesNotResolve()
}//end class
