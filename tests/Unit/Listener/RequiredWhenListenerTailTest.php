<?php

/**
 * Tail test for RequiredWhenListener: an update without the stored object is judged on the new object alone.
 *
 * An update event that carries no old object contributes no stored values, so
 * a condition the new values meet still requires its field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\RequiredWhenListener;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(RequiredWhenListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesTrait(\OCA\OpenRegister\Event\WriteVetoState::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals::class)]
final class RequiredWhenListenerTailTest extends TestCase {

	public function testAnUpdateWithoutTheStoredObjectIsJudgedOnTheNewObjectAlone(): void {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setUuid('12121212-1212-1212-1212-121212121212');
		$schema->setProperties(
			[
				'requestType' => ['type' => 'string'],
				'complaintCategory' => ['type' => 'string', 'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht']],
			]
		);
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('find')->willReturn($schema);
		$listener = new RequiredWhenListener(
			lookup: new EventSchemaLookup(
				new SchemaCatalog($this->createMock(RegisterMapperInterface::class), $mapper, $this->createMock(MagicMapperInterface::class)),
				$this->createMock(LoggerInterface::class)
			),
			rules: new \OCA\OpenRegister\Service\Schemas\RequiredWhenRefusals()
		);

		$object = new ObjectEntity();
		$object->setSchema('12121212-1212-1212-1212-121212121212');
		$object->setObject(['requestType' => 'Klacht']);
		$event = new ObjectUpdatingEvent($object, null);

		$listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(RequiredWhenListener::ERROR_CODE, $event->getErrors()['code']);
	}
}
