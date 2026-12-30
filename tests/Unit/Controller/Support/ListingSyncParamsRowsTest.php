<?php

/**
 * ListingSyncParams: rows given as objects, rows without a uuid, and a @self that is no list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use JsonSerializable;
use OCA\OpenRegister\Controller\Support\ListingSyncParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ListingSyncParams::class)]
class ListingSyncParamsRowsTest extends TestCase {

	/**
	 * A serialisable row is read through its serialised form.
	 *
	 * @return void
	 */
	public function testASerialisableRowGivesItsUuid(): void {
		$row = new class implements JsonSerializable {
			/**
			 * The row as an array.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'u-9']];
			}//end jsonSerialize()
		};

		$this->assertSame('u-9', ListingSyncParams::uuidOf($row));
		$this->assertSame('u-9', ListingSyncParams::nextCursor([['id' => 'u-1'], $row], 2));
	}//end testASerialisableRowGivesItsUuid()

	/**
	 * Rows without a usable uuid give none.
	 *
	 * @return void
	 */
	public function testARowWithoutUuidGivesNone(): void {
		$this->assertNull(ListingSyncParams::uuidOf(['title' => 'x']));
		$this->assertNull(ListingSyncParams::uuidOf(['@self' => ['id' => '']]));
		$this->assertNull(ListingSyncParams::uuidOf(['uuid' => ['nested']]));
		$this->assertNull(ListingSyncParams::uuidOf('u-1'));
	}//end testARowWithoutUuidGivesNone()

	/**
	 * A @self filter that is no list is replaced by the bound.
	 *
	 * @return void
	 */
	public function testANonListSelfFilterIsReplacedByTheBound(): void {
		$params = ListingSyncParams::rewrite(['@self' => 'garbage'], 'Tue, 01 Dec 2026 10:00:00 GMT');

		$this->assertSame(['updated' => ['gt' => '2026-12-01T10:00:00+00:00']], $params['@self']);
	}//end testANonListSelfFilterIsReplacedByTheBound()
}//end class
