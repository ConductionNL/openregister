<?php

/**
 * The object, schema and action key of one object action about to run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ObjectActionCall hands the runner the very object, schema and key it was built with.
 */
#[CoversClass(ObjectActionCall::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
final class ObjectActionCallTest extends TestCase {

	/**
	 * The object, schema and key are the instances and text given to the constructor.
	 *
	 * @return void
	 */
	public function testItCarriesTheObjectTheSchemaAndTheKey(): void {
		$object = new ObjectEntity();
		$schema = new Schema();

		$call = new ObjectActionCall(object: $object, schema: $schema, key: 'approve');

		$this->assertSame(expected: $object, actual: $call->object);
		$this->assertSame(expected: $schema, actual: $call->schema);
		$this->assertSame(expected: 'approve', actual: $call->key);
	}//end testItCarriesTheObjectTheSchemaAndTheKey()

	/**
	 * The call cannot be pointed at another action once it is made.
	 *
	 * @return void
	 */
	public function testTheKeyCannotBeChanged(): void {
		$call = new ObjectActionCall(object: new ObjectEntity(), schema: new Schema(), key: 'approve');

		$this->expectException(exception: Error::class);
		$call->key = 'reject';
	}//end testTheKeyCannotBeChanged()
}//end class
