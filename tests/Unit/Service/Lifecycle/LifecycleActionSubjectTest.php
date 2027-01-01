<?php

/**
 * Tests for LifecycleActionSubject: an object and its schema, and the object's current lifecycle value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionSubject;
use PHPUnit\Framework\TestCase;

final class LifecycleActionSubjectTest extends TestCase {

	public function testItKeepsTheObjectAndTheSchemaItWasGiven(): void {
		$object = new ObjectEntity();
		$schema = new Schema();

		$subject = new LifecycleActionSubject(object: $object, schema: $schema);

		self::assertSame($object, $subject->object);
		self::assertSame($schema, $subject->schema);
	}

	public function testTheCurrentValueIsTheFieldAsAString(): void {
		$object = new ObjectEntity();
		$object->setObject(['status' => 'open', 'stage' => 3]);
		$subject = new LifecycleActionSubject(object: $object, schema: new Schema());

		self::assertSame('open', $subject->current(field: 'status'));
		self::assertSame('3', $subject->current(field: 'stage'));
	}

	public function testAFieldTheObjectDoesNotHaveIsEmpty(): void {
		$object = new ObjectEntity();
		$object->setObject(['status' => 'open']);
		$subject = new LifecycleActionSubject(object: $object, schema: new Schema());

		self::assertSame('', $subject->current(field: 'phase'));
		self::assertSame('', $subject->current(field: ''));
	}
}
