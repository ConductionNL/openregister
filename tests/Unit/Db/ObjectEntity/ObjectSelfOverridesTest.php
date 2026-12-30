<?php

/**
 * ObjectSelfOverrides: an extended '@self' block replacing rendered metadata.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\ObjectEntity
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\ObjectEntity;

use OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
class ObjectSelfOverridesTest extends TestCase {

	/**
	 * Without an '@self' array nothing changes.
	 *
	 * @return void
	 */
	public function testNoSelfLeavesTheArray(): void {
		$base = ['register' => '1', 'organisation' => 'o1'];
		$this->assertSame($base, (new ObjectSelfOverrides(ownOrganisation: 'o1'))->apply(objectArray: $base, object: []));
		$this->assertSame($base, (new ObjectSelfOverrides(ownOrganisation: 'o1'))->apply(objectArray: $base, object: ['@self' => 'x']));
	}//end testNoSelfLeavesTheArray()

	/**
	 * Only expanded (array) values replace register, schema, owner and application.
	 *
	 * @return void
	 */
	public function testOnlyExpandedValuesReplace(): void {
		$base = ['register' => '1', 'schema' => '2', 'owner' => 'bob', 'application' => 'app'];
		$self = ['register' => ['id' => 1], 'schema' => '2x', 'owner' => ['uid' => 'bob'], 'name' => ['ignored']];
		$result = (new ObjectSelfOverrides(ownOrganisation: null))->apply(objectArray: $base, object: ['@self' => $self]);

		$this->assertSame(['id' => 1], $result['register']);
		$this->assertSame('2', $result['schema']);
		$this->assertSame(['uid' => 'bob'], $result['owner']);
		$this->assertSame('app', $result['application']);
		$this->assertArrayNotHasKey('name', $result);
	}//end testOnlyExpandedValuesReplace()

	/**
	 * The organisation is replaced only by an expanded block naming the entity's own organisation.
	 *
	 * @return void
	 */
	public function testOrganisationOnlyWhenItIsTheOwnOne(): void {
		$base = ['organisation' => 'o1'];
		$own = ['uuid' => 'o1', 'name' => 'Own'];
		$other = ['uuid' => 'o2'];
		$overrides = new ObjectSelfOverrides(ownOrganisation: 'o1');

		$this->assertSame($own, $overrides->apply(objectArray: $base, object: ['@self' => ['organisation' => $own]])['organisation']);
		$byId = ['id' => 'o1'];
		$this->assertSame($byId, $overrides->apply(objectArray: $base, object: ['@self' => ['organisation' => $byId]])['organisation']);
		$this->assertSame('o1', $overrides->apply(objectArray: $base, object: ['@self' => ['organisation' => $other]])['organisation']);
		$this->assertSame('o1', $overrides->apply(objectArray: $base, object: ['@self' => ['organisation' => 'o2']])['organisation']);
		$this->assertSame('o1', (new ObjectSelfOverrides(ownOrganisation: null))->apply(objectArray: $base, object: ['@self' => ['organisation' => $own]])['organisation']);
	}//end testOrganisationOnlyWhenItIsTheOwnOne()
}//end class
