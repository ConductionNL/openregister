<?php

/**
 * Direct test of an object's collaboration resource id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Collaboration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Collaboration;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Collaboration\ObjectCollections;
use OCA\OpenRegister\Collaboration\ObjectResourceId;
use OCA\OpenRegister\Collaboration\ObjectResourceProvider;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins ObjectResourceId and that the provider and the collections answer the same.
 */
#[CoversClass(\OCA\OpenRegister\Collaboration\ObjectResourceId::class)]
#[CoversClass(\OCA\OpenRegister\Collaboration\ObjectResourceProvider::class)]
#[CoversClass(\OCA\OpenRegister\Collaboration\ObjectCollections::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ObjectResourceIdTest extends TestCase {

	/**
	 * A uuid the tests place the object at.
	 */
	private const UUID = '5f0c2a6e-1b2c-4d3e-8f9a-0b1c2d3e4f5a';

	/**
	 * A resource id parses into register, schema and uuid; anything else is null.
	 *
	 * @return void
	 */
	public function testParse(): void {
		$this->assertSame(['register' => 3, 'schema' => 7, 'uuid' => self::UUID], ObjectResourceId::parse(resourceId: '3/7/' . self::UUID));
		$this->assertNull(ObjectResourceId::parse(resourceId: '3/7'));
		$this->assertNull(ObjectResourceId::parse(resourceId: 'x/7/' . self::UUID));
		$this->assertNull(ObjectResourceId::parse(resourceId: '3/7/a b'));
	}//end testParse()

	/**
	 * An object with register, schema and uuid has an id; one without has none.
	 *
	 * @return void
	 */
	public function testFromObject(): void {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setUuid(self::UUID);

		$this->assertSame('3/7/' . self::UUID, ObjectResourceId::fromObject(object: $object));
		$this->assertNull(ObjectResourceId::fromObject(object: new ObjectEntity()));
	}//end testFromObject()

	/**
	 * The provider's parse() and the collections' resourceId() delegate.
	 *
	 * @return void
	 */
	public function testTheOldReadersDelegate(): void {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setUuid(self::UUID);

		$this->assertSame(ObjectResourceId::fromObject(object: $object), ObjectCollections::resourceId(object: $object));
		$this->assertSame(ObjectResourceId::parse(resourceId: '3/7/' . self::UUID), ObjectResourceProvider::parse(resourceId: '3/7/' . self::UUID));
	}//end testTheOldReadersDelegate()
}//end class
