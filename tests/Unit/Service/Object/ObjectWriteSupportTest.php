<?php

/**
 * The write support helper keeps the guards and claims ObjectWrites delegates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\EmptyPropertyClaim;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ObjectWriteSupport;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Object check, unscoped guards and the empty-property claim.
 *
 * @spec openspec/specs/declared-actions/spec.md
 */
class ObjectWriteSupportTest extends TestCase {

	public function testRequireObjectReturnsAnObjectEntity(): void {
		$object = new ObjectEntity();

		self::assertSame($object, (new ObjectWriteSupport())->requireObject(stored: $object));
	}

	public function testRequireObjectRefusesAnythingElse(): void {
		$this->expectException(UnexpectedValueException::class);

		(new ObjectWriteSupport())->requireObject(stored: null);
	}

	public function testUnscopedGuardsSkipRbacAndMultitenancy(): void {
		$guards = (new ObjectWriteSupport())->unscopedGuards();

		self::assertFalse($guards->rbac);
		self::assertFalse($guards->multitenancy);
	}

	public function testHoldAndReleaseTakeAndDropTheClaim(): void {
		$support = new ObjectWriteSupport();

		$support->hold(uuid: 'u-9', property: 'title');
		self::assertSame('title', EmptyPropertyClaim::consume(uuid: 'u-9'));

		$support->hold(uuid: 'u-9', property: 'title');
		$support->release(uuid: 'u-9');
		self::assertNull(EmptyPropertyClaim::consume(uuid: 'u-9'));
	}
}
