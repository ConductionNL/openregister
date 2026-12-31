<?php

/**
 * BrpFamilyReferenceKeyTest: a relative's reference is a truncated HMAC keyed by the instance secret.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpFamilyReferenceKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The family reference of one relative.
 */
#[CoversClass(BrpFamilyReferenceKey::class)]
final class BrpFamilyReferenceKeyTest extends TestCase {

	public function testTheReferenceIsTheTruncatedHmacOverResidentAndRelative(): void {
		$expected = substr(hash_hmac('sha256', '999993653:999990019', 'instance-secret'), 0, 32);

		$key      = new BrpFamilyReferenceKey(secret: 'instance-secret');

		$this->assertSame($expected, $key->referenceFor(residentBsn: '999993653', relativeBsn: '999990019'));
	}

	public function testAReferenceIsThirtyTwoLowercaseHexCharacters(): void {
		$reference = (new BrpFamilyReferenceKey(secret: 's'))->referenceFor(residentBsn: '1', relativeBsn: '2');

		$this->assertSame(BrpFamilyReferenceKey::LENGTH, strlen($reference));
		$this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $reference);
	}

	public function testResidentAndRelativeAreNotInterchangeable(): void {
		$key = new BrpFamilyReferenceKey(secret: 's');

		$this->assertNotSame($key->referenceFor(residentBsn: '1', relativeBsn: '2'), $key->referenceFor(residentBsn: '2', relativeBsn: '1'));
	}

	public function testAnotherSecretGivesAnotherReference(): void {
		$this->assertNotSame(
			(new BrpFamilyReferenceKey(secret: 'a'))->referenceFor(residentBsn: '1', relativeBsn: '2'),
			(new BrpFamilyReferenceKey(secret: 'b'))->referenceFor(residentBsn: '1', relativeBsn: '2')
		);
	}
}//end class
