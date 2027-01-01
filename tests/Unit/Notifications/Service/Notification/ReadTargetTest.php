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

		$this->assertSame($object, $target->object);
		$this->assertSame($schema, $target->schema);
		$this->assertSame('o-7', $target->object->getUuid());
		$this->assertSame('case', $target->schema->getSlug());
	}
}//end class
