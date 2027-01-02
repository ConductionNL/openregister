<?php

/**
 * Tests the cases panel for a link without a schema: no schema is looked up to
 * name a group for it, and the row is counted apart rather than grouped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/integration-contacts/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\Integration\ContactCasesPanel;
use OCA\OpenRegister\Service\Integration\ContactCasesReader;
use OCA\OpenRegister\Service\Integration\ContactCasesResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(ContactCasesReader::class)]
#[UsesClass(ContactCasesResolver::class)]
#[UsesClass(ContactCasesPanel::class)]
#[UsesClass(ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ContactCasesReaderTailTest extends TestCase {

	public function testASchemalessLinkIsLeftOutWithoutLookingUpASchema(): void {
		$contacts = $this->createMock(ContactService::class);
		$contacts->method('getObjectsForContact')->willReturn(
			[['objectUuid' => 'case-1', 'registerId' => 3, 'role' => 'requester']]
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('3');
		$object->setObject(['title' => 'Bouwvergunning']);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->once())->method('find')->with('case-1')->willReturn($object);

		$panel = (new ContactCasesReader(
			contacts: $contacts,
			resolver: new ContactCasesResolver(new ContactCasesPanel(), $this->createMock(LoggerInterface::class)),
			objects: $finder,
			schemas: $schemas
		))->forContact(contactUid: 'piet-jansen');

		$this->assertSame(0, $panel['total']);
		$this->assertArrayNotHasKey('unreadable', $panel);
		$this->assertSame([], $panel['groups']);
	}//end testASchemalessLinkIsLeftOutWithoutLookingUpASchema()

	public function testAnObjectWithoutItsRegisterAndSchemaIsLinkedUnderTheLinksIds(): void {
		$contacts = $this->createMock(ContactService::class);
		$contacts->method('getObjectsForContact')->willReturn(
			[['objectUuid' => 'case-1', 'registerId' => 3, 'schemaId' => 7, 'role' => 'requester']]
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new \RuntimeException('no schema'));

		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setObject(['title' => 'Bouwvergunning']);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willReturn($object);

		$panel = (new ContactCasesReader(
			contacts: $contacts,
			resolver: new ContactCasesResolver(new ContactCasesPanel(), $this->createMock(LoggerInterface::class)),
			objects: $finder,
			schemas: $schemas
		))->forContact(contactUid: 'piet-jansen');

		$this->assertArrayNotHasKey('unreadable', $panel);
		$this->assertSame(['/apps/openregister/objects/3/7/case-1'], array_column($panel['groups'][0]['rows'], 'url'));
	}//end testAnObjectWithoutItsRegisterAndSchemaIsLinkedUnderTheLinksIds()
}//end class
