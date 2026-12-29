<?php

/**
 * ObjectIntegrationGuardTest — the access checks in front of an object's integrations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectIntegrationGuard;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Guard answers: 404 for an unreadable object, 403 for a missing update right, null when allowed.
 */
final class ObjectIntegrationGuardTest extends TestCase {

	/**
	 * The object service the guard resolves through.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	/**
	 * The schema loader.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * The update-right check.
	 *
	 * @var ObjectAccessInterface&MockObject
	 */
	private ObjectAccessInterface $access;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->access  = $this->createMock(ObjectAccessInterface::class);
	}//end setUp()

	/**
	 * The guard under test.
	 *
	 * @return ObjectIntegrationGuard The guard over the mocks.
	 */
	private function guard(): ObjectIntegrationGuard {
		return new ObjectIntegrationGuard(objectService: $this->objects, schemaMapper: $this->schemas, permissions: $this->access);
	}//end guard()

	/**
	 * A resolvable object with a uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('11111111-1111-4111-8111-111111111111');
		$object->setOwner('alice');

		return $object;
	}//end object()

	/**
	 * An object that does not exist answers 404, not an error.
	 *
	 * @return void
	 */
	public function testAnObjectThatDoesNotExistAnswers404(): void {
		$this->objects->method('setObject')->willThrowException(new \RuntimeException('Object not found in magic table'));

		$denial = $this->guard()->access(route: new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $denial?->getStatus());
	}//end testAnObjectThatDoesNotExistAnswers404()

	/**
	 * An object without a uuid is treated as not found.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutUuidAnswers404(): void {
		$this->objects->method('getObject')->willReturn(new ObjectEntity());

		$denial = $this->guard()->access(route: new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $denial?->getStatus());
	}//end testAnObjectWithoutUuidAnswers404()

	/**
	 * A readable object passes and its uuid is what the guard hands on.
	 *
	 * @return void
	 */
	public function testAReadableObjectPassesAndExposesItsUuid(): void {
		$object = $this->object();
		$this->objects->method('getObject')->willReturn($object);
		$guard = $this->guard();

		$denial = $guard->access(route: new ObjectLinkRoute(register: 'r', schema: 's', id: 'a-slug'));

		$this->assertNull($denial);
		$this->assertSame($object, $guard->object());
		$this->assertSame('11111111-1111-4111-8111-111111111111', $guard->uuid());
	}//end testAReadableObjectPassesAndExposesItsUuid()

	/**
	 * Before a guard passed there is no object and the uuid is empty.
	 *
	 * @return void
	 */
	public function testNothingIsResolvedBeforeAGuardPassed(): void {
		$guard = $this->guard();

		$this->assertNull($guard->object());
		$this->assertSame('', $guard->uuid());
	}//end testNothingIsResolvedBeforeAGuardPassed()

	/**
	 * A write by a caller without the update right answers 403.
	 *
	 * @return void
	 */
	public function testAWriteWithoutTheUpdateRightAnswers403(): void {
		$this->objects->method('getObject')->willReturn($this->object());
		$this->objects->method('getCurrentSchemaEntity')->willReturn(new Schema());
		$this->access->method('hasPermission')->willReturn(false);

		$denial = $this->guard()->update(route: new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $denial?->getStatus());
	}//end testAWriteWithoutTheUpdateRightAnswers403()

	/**
	 * A write when the schema does not resolve is refused as well.
	 *
	 * @return void
	 */
	public function testAWriteWhenTheSchemaDoesNotResolveAnswers403(): void {
		$this->objects->method('getObject')->willReturn($this->object());
		$this->objects->method('getCurrentSchemaEntity')->willReturn(null);
		$this->access->expects($this->never())->method('hasPermission');

		$denial = $this->guard()->update(route: new ObjectLinkRoute(register: 'r', schema: 's', id: 'x'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $denial?->getStatus());
	}//end testAWriteWhenTheSchemaDoesNotResolveAnswers403()

	/**
	 * A write by a caller holding the update right passes; a missing object stays a 404.
	 *
	 * @return void
	 */
	public function testAWriteWithTheUpdateRightPasses(): void {
		$this->objects->method('getObject')->willReturn($this->object());
		$this->objects->method('getCurrentSchemaEntity')->willReturn(new Schema());
		$this->access->method('hasPermission')->willReturn(true);

		$this->assertNull($this->guard()->update(route: new ObjectLinkRoute(register: 'r', schema: 's', id: 'x')));
	}//end testAWriteWithTheUpdateRightPasses()

	/**
	 * A schema with an object source is detected; one without, or one that fails to load, is not.
	 *
	 * @return void
	 */
	public function testObjectSourcedSchemaDetection(): void {
		$sourced = $this->createMock(Schema::class);
		$sourced->method('getObjectSource')->willReturn(['type' => 'dbal']);
		$plain = $this->createMock(Schema::class);
		$plain->method('getObjectSource')->willReturn(null);
		$this->schemas->method('find')->willReturnOnConsecutiveCalls($sourced, $plain);

		$guard = $this->guard();

		$this->assertTrue($guard->isObjectSourced(register: 'r', schema: 's'));
		$this->assertFalse($guard->isObjectSourced(register: 'r', schema: 's'));
	}//end testObjectSourcedSchemaDetection()

	/**
	 * A schema lookup that throws is not an object-sourced schema.
	 *
	 * @return void
	 */
	public function testAFailingSchemaLookupIsNotObjectSourced(): void {
		$this->schemas->method('find')->willThrowException(new \RuntimeException('gone'));

		$this->assertFalse($this->guard()->isObjectSourced(register: 'r', schema: 's'));
	}//end testAFailingSchemaLookupIsNotObjectSourced()
}//end class
