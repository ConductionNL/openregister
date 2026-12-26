<?php

/**
 * Tests for OwnIdProperty: a schema's own `id` property is data, not the identifier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\OwnIdProperty;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\OwnIdProperty
 */
class OwnIdPropertyTest extends TestCase {

	private function schema(bool $ownId): Schema {
		$schema = new Schema();
		$schema->setProperties($ownId ? ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']] : ['name' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	public function testSplitKeepsAnOwnedIdInTheData(): void {
		$split = fn (array $d): array => [($d['@self']['id'] ?? null), [], array_diff_key($d, ['@self' => 1])];

		[$uuid, , $data] = OwnIdProperty::split(['id' => 7, 'name' => 'x'], $this->schema(true), $split);
		$this->assertNull($uuid);
		$this->assertSame(['name' => 'x', 'id' => 7], $data);

		[$uuid, , $data] = OwnIdProperty::split(['id' => 7, '@self' => ['id' => 'abc']], $this->schema(true), $split);
		$this->assertSame('abc', $uuid);
		$this->assertSame(7, $data['id']);

		[, , $data] = OwnIdProperty::split(['id' => 'abc', 'name' => 'x'], $this->schema(false), fn (array $d): array => [null, [], $d]);
		$this->assertSame(['id' => 'abc', 'name' => 'x'], $data, 'without an own id the split sees the id');
	}//end testSplitKeepsAnOwnedIdInTheData()

	public function testWithoutIdentifierAndCandidate(): void {
		$this->assertSame(['name' => 'x'], OwnIdProperty::withoutIdentifier(['id' => 'a', 'name' => 'x'], $this->schema(false)));
		$this->assertSame(['id' => 7], OwnIdProperty::withoutIdentifier(['id' => 7], $this->schema(true)));
		$this->assertNull(OwnIdProperty::identifierCandidate(['id' => 7], $this->schema(true)));
		$this->assertSame('a', OwnIdProperty::identifierCandidate(['id' => 'a'], $this->schema(false)));
		$this->assertSame('a', OwnIdProperty::identifierCandidate(['id' => 'a'], null));
	}//end testWithoutIdentifierAndCandidate()

	public function testWithoutInjectedUuid(): void {
		$uuid = '7c1d4a3e-5b1f-4f0e-9d0a-0f7a5a2f9c11';
		$this->assertSame([], OwnIdProperty::withoutInjectedUuid(['id' => $uuid], $this->schema(true)));
		$this->assertSame(['id' => 7], OwnIdProperty::withoutInjectedUuid(['id' => 7], $this->schema(true)));
		$this->assertSame(['id' => $uuid], OwnIdProperty::withoutInjectedUuid(['id' => $uuid], $this->schema(false)));
	}//end testWithoutInjectedUuid()
}//end class
