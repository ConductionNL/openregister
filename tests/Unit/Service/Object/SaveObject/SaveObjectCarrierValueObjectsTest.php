<?php

/**
 * The save-pipeline carriers ComputedPass, EntityLookup and RelationScan hold exactly what they were built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Service\Object\SaveObject\EntityLookup;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The save-pipeline carriers ComputedPass, EntityLookup and RelationScan hold exactly what they were built with.
 */
#[CoversClass(ComputedPass::class)]
#[CoversClass(EntityLookup::class)]
#[CoversClass(RelationScan::class)]
final class SaveObjectCarrierValueObjectsTest extends TestCase {
	public function testComputedPassDefaultsToSave(): void {
		$schema = $this->createMock(Schema::class);

		$pass = new ComputedPass(schema: $schema);

		self::assertSame($schema, $pass->schema);
		self::assertSame('save', $pass->evaluateOn);
		self::assertSame('read', (new ComputedPass($schema, 'read'))->evaluateOn);
	}

	public function testEntityLookupCarriesItsFinders(): void {
		$find    = static fn (string $id): string => 'one:' . $id;
		$findAll = static fn (): array => ['all'];

		$lookup = new EntityLookup(kind: 'register', find: $find, findAll: $findAll);

		self::assertSame('register', $lookup->kind);
		self::assertSame('one:5', ($lookup->find)('5'));
		self::assertSame(['all'], ($lookup->findAll)());
	}

	public function testRelationScanDefaults(): void {
		$scan = new RelationScan(data: ['a' => 'b']);

		self::assertSame(['a' => 'b'], $scan->data);
		self::assertSame('', $scan->prefix);
		self::assertNull($scan->schema);

		$schema = $this->createMock(Schema::class);
		$nested = new RelationScan(data: [], prefix: 'parent.', schema: $schema);
		self::assertSame('parent.', $nested->prefix);
		self::assertSame($schema, $nested->schema);
	}
}
