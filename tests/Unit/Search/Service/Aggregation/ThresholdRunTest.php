<?php

/**
 * Tests for ThresholdRun: one threshold notification's run and its state key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\ThresholdRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThresholdRun::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectEntity::class)]
class ThresholdRunTest extends TestCase {

	/**
	 * A schema with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()

	public function testARunKeepsItsSchemaObjectAndNotification(): void {
		$schema = $this->schema(12);
		$object = new ObjectEntity();
		$run = new ThresholdRun($schema, $object, 'backlog-high');

		$this->assertSame($schema, $run->schema);
		$this->assertSame($object, $run->object);
		$this->assertSame('backlog-high', $run->notificationName);
	}//end testARunKeepsItsSchemaObjectAndNotification()

	public function testTheStateKeyIsPerSchemaAndNotification(): void {
		$object = new ObjectEntity();

		$this->assertSame('threshold:12:backlog-high', (new ThresholdRun($this->schema(12), $object, 'backlog-high'))->stateKey());
		$this->assertNotSame(
			(new ThresholdRun($this->schema(12), $object, 'backlog-high'))->stateKey(),
			(new ThresholdRun($this->schema(13), $object, 'backlog-high'))->stateKey(),
			'Two schemas never share a notification state.'
		);
	}//end testTheStateKeyIsPerSchemaAndNotification()
}//end class
