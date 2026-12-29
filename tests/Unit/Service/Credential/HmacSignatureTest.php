<?php

/**
 * Tests for HmacSignature: which secret selectors it knows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme::class)]
class HmacSignatureTest extends TestCase {
	public function testKnownSelectors(): void {
		$this->assertTrue(HmacSignature::isKnownSelector('plain'));
		$this->assertTrue(HmacSignature::isKnownSelector('anyJsonValue'));
		$this->assertTrue(HmacSignature::isKnownSelector('jsonMember:webhookSecret'));
		$this->assertFalse(HmacSignature::isKnownSelector('jsonMember: '));
		$this->assertFalse(HmacSignature::isKnownSelector('firstJsonValue'));
	}//end testKnownSelectors()
}//end class
