<?php

/**
 * DraftAddress: a draft's register, schema and uuid.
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(DraftAddress::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class DraftAddressTest extends TestCase {

	public function testItHoldsTheRegisterTheSchemaAndTheDraftId(): void {
		$register = new Register();
		$schema   = new Schema();

		$address = new DraftAddress(register: $register, schema: $schema, draftId: 'd-1');

		$this->assertSame(expected: $register, actual: $address->register);
		$this->assertSame(expected: $schema, actual: $address->schema);
		$this->assertSame(expected: 'd-1', actual: $address->draftId);
	}//end testItHoldsTheRegisterTheSchemaAndTheDraftId()

	public function testAnEmptyDraftIdNamesNoDraft(): void {
		$address = new DraftAddress(register: new Register(), schema: new Schema(), draftId: '');

		$this->assertSame(expected: '', actual: $address->draftId);
	}//end testAnEmptyDraftIdNamesNoDraft()
}//end class
