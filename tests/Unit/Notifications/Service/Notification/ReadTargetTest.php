<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReadTarget carries the object and the schema a read check asks about.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\ReadTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReadTarget::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
class ReadTargetTest extends TestCase {

	public function testItKeepsTheObjectAndItsSchema(): void {
		$object = new ObjectEntity();
		$object->setUuid('o-7');
		$schema = new Schema();
		$schema->setSlug('case');

		$target = new ReadTarget(object: $object, schema: $schema);

		$this->assertSame(expected: $object, actual: $target->object);
		$this->assertSame(expected: $schema, actual: $target->schema);
		$this->assertSame(expected: 'o-7', actual: $target->object->getUuid());
		$this->assertSame(expected: 'case', actual: $target->schema->getSlug());
	}
}//end class
