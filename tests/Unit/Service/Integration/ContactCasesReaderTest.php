<?php

/**
 * Tests the cases panel of one contact as the endpoint reads it: links from the
 * caller's address books, grouped under the schema's title, objects read with
 * the caller's rights, a refused read counted and not named.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\Integration\ContactCasesPanel;
use OCA\OpenRegister\Service\Integration\ContactCasesReader;
use OCA\OpenRegister\Service\Integration\ContactCasesResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ContactCasesReaderTest extends TestCase {

	/**
	 * An object as the finder returns it.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setObject($data);
		return $object;
	}//end object()

	/**
	 * Two readable cases come back with their role, title and status; a refused read is left out.
	 *
	 * @spec openspec/specs/integration-contacts/spec.md#scenario-a-contact-linked-to-two-cases-shows-both
	 *
	 * @return void
	 */
	public function testTwoReadableCasesAndOneRefusedRead(): void {
		$contacts = $this->createMock(ContactService::class);
		$contacts->expects($this->once())->method('getObjectsForContact')->with('piet-jansen')->willReturn(
			[
				['objectUuid' => 'case-1', 'registerId' => 3, 'schemaId' => 7, 'role' => 'requester'],
				['objectUuid' => 'case-2', 'registerId' => 3, 'schemaId' => 7, 'role' => 'requester'],
				['objectUuid' => 'secret-1', 'registerId' => 9, 'schemaId' => 11, 'role' => 'subject'],
			]
		);

		$caseSchema = new Schema();
		$caseSchema->setTitle('Zaak');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->exactly(2))->method('find')->willReturnCallback(
			static function ($id) use ($caseSchema): Schema {
				if ((string)$id === '7') {
					return $caseSchema;
				}

				throw new \RuntimeException('not found');
			}
		);

		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willReturnCallback(
			function ($uuid, $register = null, $schema = null, $includeDeleted = false, $_rbac = true, $_multitenancy = true): ObjectEntity {
				$this->assertTrue($_rbac, 'a linked object is read with the caller\'s rights');
				$this->assertTrue($_multitenancy);
				return match ($uuid) {
					'case-1' => $this->object('case-1', ['title' => 'Bouwvergunning Dorpsstraat 1', 'status' => 'open']),
					'case-2' => $this->object('case-2', ['name' => 'Kapvergunning', 'status' => 'afgehandeld']),
					default  => throw new NotAuthorizedException('no'),
				};
			}
		);

		$reader = new ContactCasesReader(
			contacts: $contacts,
			resolver: new ContactCasesResolver(new ContactCasesPanel(), $this->createMock(LoggerInterface::class)),
			objects: $finder,
			schemas: $schemas
		);
		$panel = $reader->forContact(contactUid: 'piet-jansen');

		$this->assertSame(2, $panel['total'] - $panel['unreadable']);
		$this->assertSame(1, $panel['unreadable']);
		$this->assertFalse($panel['truncated']);
		$this->assertCount(1, $panel['groups']);
		$group = $panel['groups'][0];
		$this->assertSame('Zaak', $group['label']);
		$titles = array_column($group['rows'], 'title');
		sort($titles);
		$this->assertSame(['Bouwvergunning Dorpsstraat 1', 'Kapvergunning'], $titles);
		$this->assertSame(['requester', 'requester'], array_column($group['rows'], 'role'));
		$this->assertContains('/apps/openregister/objects/3/7/case-1', array_column($group['rows'], 'url'));
		$this->assertStringNotContainsString('secret-1', json_encode($panel));
	}//end testTwoReadableCasesAndOneRefusedRead()

	public function testAContactWithoutLinksIsAnEmptyPanel(): void {
		$contacts = $this->createMock(ContactService::class);
		$contacts->method('getObjectsForContact')->willReturn([]);

		$panel = (new ContactCasesReader(
			contacts: $contacts,
			resolver: new ContactCasesResolver(new ContactCasesPanel(), $this->createMock(LoggerInterface::class)),
			objects: $this->createMock(MagicObjectFinderInterface::class),
			schemas: $this->createMock(SchemaMapperInterface::class)
		))->forContact(contactUid: 'nobody');

		$this->assertSame(['groups' => [], 'unreadable' => 0, 'total' => 0, 'truncated' => false], $panel);
	}//end testAContactWithoutLinksIsAnEmptyPanel()
}//end class
