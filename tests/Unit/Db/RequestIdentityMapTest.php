<?php

/**
 * The request identity map shared by SchemaMapper and RegisterMapper.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RequestIdentityMap;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class RequestIdentityMapTest extends TestCase {
	private static function schema(int $id, ?string $uuid, ?string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setUuid($uuid);
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	public function testTheKeyIsTheLowerCasedIdentifierAndTheOrganisationFlag(): void {
		$this->assertSame('publicatie:1', RequestIdentityMap::key('Publicatie', true));
		$this->assertSame('42:0', RequestIdentityMap::key(42, false));
	}//end testTheKeyIsTheLowerCasedIdentifierAndTheOrganisationFlag()

	public function testAnEntityIsFoundByEveryIdentifierItWasRememberedUnder(): void {
		$map = new RequestIdentityMap();
		$schema = self::schema(7, 'UUID-7', 'Seven');

		$map->remember($schema, true, ['seven', 7, 'UUID-7', 'Seven']);

		$this->assertSame($schema, $map->get('SEVEN', true));
		$this->assertSame($schema, $map->get('7', true));
		$this->assertSame($schema, $map->get('uuid-7', true));
		$this->assertSame(['seven:1', '7:1', 'uuid-7:1'], $map->keys());
	}//end testAnEntityIsFoundByEveryIdentifierItWasRememberedUnder()

	public function testTheOrganisationScopeIsPartOfTheKey(): void {
		$map = new RequestIdentityMap();
		$map->remember(self::schema(7, null, 'seven'), true, ['seven']);

		$this->assertNull($map->get('seven', false));
	}//end testTheOrganisationScopeIsPartOfTheKey()

	public function testNullAliasesAreSkipped(): void {
		$map = new RequestIdentityMap();
		$map->remember(self::schema(7, null, null), false, [7, 7, null, null]);

		$this->assertSame(['7:0'], $map->keys());
	}//end testNullAliasesAreSkipped()

	public function testForgettingAnIdDropsOnlyItsEntries(): void {
		$map = new RequestIdentityMap();
		$seven = self::schema(7, 'u7', 's7');
		$register = new Register();
		$register->setId(8);
		$map->remember($seven, true, [7, 'u7', 's7']);
		$map->remember($seven, false, [7]);
		$map->remember($register, true, [8]);

		$map->forget(7);

		$this->assertSame(['8:1'], $map->keys());
		$this->assertSame($register, $map->get(8, true));
	}//end testForgettingAnIdDropsOnlyItsEntries()

	public function testClearDropsEverything(): void {
		$map = new RequestIdentityMap();
		$map->remember(self::schema(7, null, null), true, [7]);

		$map->clear();

		$this->assertSame([], $map->keys());
		$this->assertNull($map->get(7, true));
	}//end testClearDropsEverything()

	public function testAFullListIsHandedOutAsCopiesInOrder(): void {
		$map = new RequestIdentityMap();
		$seven = self::schema(7, 'u7', 'seven');
		$eight = self::schema(8, 'u8', 'eight');

		$map->rememberAll(false, [7 => $seven, 8 => $eight]);
		$first = $map->all(false);
		$first[0]->setSlug('changed');
		$second = $map->all(false);

		$this->assertSame([7, 8], array_map(static fn ($schema) => $schema->getId(), $second));
		$this->assertSame('seven', $second[0]->getSlug());
		$this->assertNotSame($seven, $second[0]);
		$this->assertNotSame($first[0], $second[0]);
		$seven->setSlug('changed after');
		$this->assertSame('seven', $map->all(false)[0]->getSlug());
	}//end testAFullListIsHandedOutAsCopiesInOrder()

	public function testAFullListIsKeptPerOrganisationScope(): void {
		$map = new RequestIdentityMap();
		$map->rememberAll(true, [self::schema(7, null, 'seven')]);

		$this->assertNull($map->all(false));
		$this->assertCount(1, $map->all(true));
		$map->rememberAll(false, []);
		$this->assertSame([], $map->all(false));
	}//end testAFullListIsKeptPerOrganisationScope()

	public function testForgettingAnyEntityDropsTheFullLists(): void {
		$map = new RequestIdentityMap();
		$map->remember(self::schema(8, null, null), true, [8]);
		$map->rememberAll(true, [self::schema(7, null, null)]);

		$map->forget(99);

		$this->assertNull($map->all(true));
		$this->assertNotNull($map->get(8, true));
	}//end testForgettingAnyEntityDropsTheFullLists()

	public function testForgetAllKeepsTheEntriesFoundByIdentifier(): void {
		$map = new RequestIdentityMap();
		$seven = self::schema(7, null, null);
		$map->remember($seven, true, [7]);
		$map->rememberAll(true, [$seven]);
		$map->rememberAll(false, [$seven]);

		$map->forgetAll();

		$this->assertNull($map->all(true));
		$this->assertNull($map->all(false));
		$this->assertSame($seven, $map->get(7, true));
	}//end testForgetAllKeepsTheEntriesFoundByIdentifier()

	public function testClearDropsTheFullListsToo(): void {
		$map = new RequestIdentityMap();
		$map->rememberAll(true, [self::schema(7, null, null)]);

		$map->clear();

		$this->assertNull($map->all(true));
	}//end testClearDropsTheFullListsToo()

	public function testOnlyIdsNotHeldUnfilteredAreLeftToRead(): void {
		$map = new RequestIdentityMap();
		$held = new Register();
		$held->setId(7);
		$map->remember(entity: $held, multitenancy: false, identifiers: [7]);
		$filtered = new Register();
		$filtered->setId(9);
		$map->remember(entity: $filtered, multitenancy: true, identifiers: [9]);

		$this->assertSame([8, 9], $map->idsNotHeldUnfiltered(ids: [7, '8', 8, 9, 'slug', 0, -3, null, '7']));
	}//end testOnlyIdsNotHeldUnfilteredAreLeftToRead()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	public function testOnlyIdsNotHeldUnderTheFilterAreLeftToRead(): void {
		$map = new RequestIdentityMap();
		$unfiltered = new Register();
		$unfiltered->setId(7);
		$map->remember(entity: $unfiltered, multitenancy: false, identifiers: [7]);
		$filtered = new Register();
		$filtered->setId(9);
		$map->remember(entity: $filtered, multitenancy: true, identifiers: [9]);

		$this->assertSame([7, 8], $map->idsNotHeld(ids: [7, '8', 8, 9, 'slug', 0, -3, null, '7'], multitenancy: true));
		$this->assertSame([8, 9], $map->idsNotHeld(ids: [7, '8', 9], multitenancy: false));
	}//end testOnlyIdsNotHeldUnderTheFilterAreLeftToRead()
}//end class
