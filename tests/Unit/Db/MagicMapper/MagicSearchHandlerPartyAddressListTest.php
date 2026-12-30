<?php

/**
 * A party schema's address list is read by the free-text scan even when it
 * declares no match type: inbound mail resolves a party by searching it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\SearchedProperty;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PropertySearchProfile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchedProperty::class)]
final class MagicSearchHandlerPartyAddressListTest extends TestCase {

	public function testThePartyAddressListIsScannedAsFullText(): void {
		$property = $this->readAs(schema: $this->partySchema(), field: 'adressen', property: ['type' => 'array']);

		$this->assertSame(['type' => 'array', 'matchType' => 'fulltext'], $property);
		$this->assertTrue($this->listSearchable(property: $property));
	}//end testThePartyAddressListIsScannedAsFullText()

	public function testAnUndeclaredListStaysOutOfTheScan(): void {
		$this->assertFalse($this->listSearchable(property: ['type' => 'array']));
	}//end testAnUndeclaredListStaysOutOfTheScan()

	public function testADeclaredMatchTypeOnTheAddressListIsKept(): void {
		$declared = ['type' => 'array', 'matchType' => 'exact'];

		$this->assertSame($declared, $this->readAs(schema: $this->partySchema(), field: 'adressen', property: $declared));
	}//end testADeclaredMatchTypeOnTheAddressListIsKept()

	public function testAnotherListOfThePartySchemaIsUntouched(): void {
		$this->assertSame(['type' => 'array'], $this->readAs(schema: $this->partySchema(), field: 'indicatoren', property: ['type' => 'array']));
	}//end testAnotherListOfThePartySchemaIsUntouched()

	public function testAListOfASchemaThatIsNoPartyIsUntouched(): void {
		$schema = new Schema();
		$schema->setConfiguration([]);

		$this->assertSame(['type' => 'array'], $this->readAs(schema: $schema, field: 'adressen', property: ['type' => 'array']));
	}//end testAListOfASchemaThatIsNoPartyIsUntouched()

	public function testAnAddressPropertyThatIsNoListIsUntouched(): void {
		$this->assertSame(['type' => 'string'], $this->readAs(schema: $this->partySchema(), field: 'adressen', property: ['type' => 'string']));
	}//end testAnAddressPropertyThatIsNoListIsUntouched()

	/**
	 * A schema declaring `adressen` as its party address list.
	 *
	 * @return Schema The schema.
	 */
	private function partySchema(): Schema {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-party' => [
					'kind' => 'person',
					'nameProperty' => 'naam',
					'addressesProperty' => 'adressen',
				],
			]
		);

		return $schema;
	}//end partySchema()

	/**
	 * The definition the free-text scan reads for one property.
	 *
	 * @param Schema $schema   The schema searched.
	 * @param string $field    The property name.
	 * @param array  $property The property definition.
	 *
	 * @return mixed The definition as read.
	 */
	private function readAs(Schema $schema, string $field, array $property): mixed {
		return (new ReflectionMethod(MagicSearchHandler::class, 'withPartyAddressMatch'))->invoke(null, $schema, new SearchedProperty(field: $field, config: $property));
	}//end readAs()

	/**
	 * Whether the scan reads this list, with the shipped search profile.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True when the list is scanned.
	 */
	private function listSearchable(array $property): bool {
		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(MagicSearchHandler::class, 'columns'))->setValue($handler, new \OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns(searchProfile: new PropertySearchProfile()));

		return (new ReflectionMethod(MagicSearchHandler::class, 'isListSearchable'))->invoke($handler, $property);
	}//end listSearchable()
}//end class
