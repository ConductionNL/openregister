<?php

/**
 * PartyAddressUnion: a merge adds the loser's new addresses to the survivor, once, and saves nothing when there is nothing new.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Listener\Support\PartyCarryOver;
use OCA\OpenRegister\Service\Party\PartyAddressUnion;
use OCA\OpenRegister\Service\Party\PartyDefinitionReader;
use OCA\OpenRegister\Service\Party\PartyServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Listener\PartyAddressUnionRun::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\PartyCarryOver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyDefinitionReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyMergeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyPropertyNames::class)]
#[CoversClass(\OCA\OpenRegister\Service\Party\PartyAddressUnion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class PartyAddressUnionTest extends TestCase {

	/** @var PartyServiceInterface&MockObject */
	private PartyServiceInterface $parties;

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var array<string, ObjectEntity> */
	private array $found = [];

	/**
	 * A survivor and a loser, each with its own addresses under "adressen".
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->parties = $this->createMock(PartyServiceInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->parties->method('find')->willReturnCallback(fn (string $partyUuid): ?ObjectEntity => ($this->found[$partyUuid] ?? null));
		$this->parties->method('addresses')->willReturnCallback(
			static function (ObjectEntity $party): array {
				$addresses = ($party->getObject()['adressen'] ?? []);
				if (is_array($addresses) === false) {
					return [];
				}

				return $addresses;
			}
		);
	}//end setUp()

	/**
	 * A party object.
	 *
	 * @param string                           $uuid      The uuid
	 * @param array<int, array<string, mixed>> $addresses Its addresses
	 *
	 * @return ObjectEntity
	 */
	private function party(string $uuid, array $addresses): ObjectEntity {
		$party = new ObjectEntity();
		$party->setUuid($uuid);
		$party->setRegister('5');
		$party->setSchema('9');
		$party->setObject(['naam' => $uuid, 'adressen' => $addresses]);
		$this->found[$uuid] = $party;

		return $party;
	}//end party()

	/**
	 * The merge step from the loser into the survivor.
	 *
	 * @param bool $union Whether the definition unites addresses
	 *
	 * @return PartyCarryOver
	 */
	private function step(bool $union=true): PartyCarryOver {
		$definition = PartyDefinitionReader::fromAnnotation(annotation: ['addressesProperty' => 'adressen', 'merge' => ['unionAddresses' => $union]]);

		return new PartyCarryOver(survivorUuid: 'survivor', fromUuid: 'loser', operationId: 'op-1', definition: $definition);
	}//end step()

	/**
	 * The loser's addresses the survivor lacks are appended, compared without case, and each only once.
	 *
	 * @return void
	 */
	public function testNewAddressesAreAppendedOnce(): void {
		$this->party(uuid: 'survivor', addresses: [['type' => 'email', 'value' => 'Jan@Example.nl']]);
		$this->party(
			uuid: 'loser',
			addresses: [
				['type' => 'email', 'value' => 'jan@example.nl'],
				['type' => 'phone', 'value' => '0612345678'],
				['type' => 'email', 'value' => 'J.Jansen@example.nl'],
				['type' => 'email', 'value' => 'j.jansen@EXAMPLE.nl'],
			]
		);

		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(
				static fn (array $data): bool => $data['naam'] === 'survivor' && $data['adressen'] === [
					['type' => 'email', 'value' => 'Jan@Example.nl'],
					['type' => 'phone', 'value' => '0612345678'],
					['type' => 'email', 'value' => 'J.Jansen@example.nl'],
				]
			),
			$this->callback(
				static fn (ObjectSaveOptions $options): bool => $options->uuid === 'survivor'
					&& $options->target->register === '5' && $options->target->schema === '9'
			)
		);

		(new PartyAddressUnion(parties: $this->parties, objects: $this->objects))->union(step: $this->step());
	}//end testNewAddressesAreAppendedOnce()

	/**
	 * A survivor whose address property is not a list gets the new addresses alone.
	 *
	 * @return void
	 */
	public function testMalformedExistingListIsReplaced(): void {
		$survivor = $this->party(uuid: 'survivor', addresses: []);
		$survivor->setObject(['naam' => 'survivor', 'adressen' => 'none']);
		$this->party(uuid: 'loser', addresses: [['type' => 'phone', 'value' => '010']]);

		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $data): bool => $data['adressen'] === [['type' => 'phone', 'value' => '010']])
		);

		(new PartyAddressUnion(parties: $this->parties, objects: $this->objects))->union(step: $this->step());
	}//end testMalformedExistingListIsReplaced()

	/**
	 * Nothing new, a missing party, or a definition that does not unite: nothing is saved.
	 *
	 * @return void
	 */
	public function testNothingToSaveSavesNothing(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$union = new PartyAddressUnion(parties: $this->parties, objects: $this->objects);

		$this->party(uuid: 'survivor', addresses: [['type' => 'email', 'value' => 'a@b.nl']]);
		$union->union(step: $this->step());

		$this->party(uuid: 'loser', addresses: [['type' => 'email', 'value' => 'A@B.NL']]);
		$union->union(step: $this->step());

		$this->party(uuid: 'loser', addresses: [['type' => 'email', 'value' => 'new@b.nl']]);
		$union->union(step: $this->step(union: false));

		unset($this->found['survivor']);
		$union->union(step: $this->step());
	}//end testNothingToSaveSavesNothing()

	/**
	 * The definition of a survivor is the party service's, and null for an unknown party.
	 *
	 * @return void
	 */
	public function testDefinitionOf(): void {
		$survivor   = $this->party(uuid: 'survivor', addresses: []);
		$definition = PartyDefinitionReader::fromAnnotation(annotation: []);
		$this->parties->method('definitionFor')->with($survivor)->willReturn($definition);
		$union = new PartyAddressUnion(parties: $this->parties, objects: $this->objects);

		$this->assertSame($definition, $union->definitionOf(survivorUuid: 'survivor'));
		$this->assertNull($union->definitionOf(survivorUuid: 'unknown'));
	}//end testDefinitionOf()
}//end class
