<?php

/**
 * HmacSignatureRule: the scheme, header and prefix a webhook signature is read with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme;
use OCA\OpenRegister\Service\Flow\HmacSignatureRule;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
class HmacSignatureRuleTest extends TestCase {

	public function testTheRuleHoldsWhatItWasGiven(): void {
		$scheme = new HmacScheme(algorithm: 'sha1', encoding: 'base64');

		$rule = new HmacSignatureRule(scheme: $scheme, header: 'X-Hub-Signature', prefix: 'sha1=');

		$this->assertSame($scheme, $rule->scheme);
		$this->assertSame('X-Hub-Signature', $rule->header);
		$this->assertSame('sha1=', $rule->prefix);
		$this->assertSame('sha1', $rule->scheme->algorithm);
		$this->assertSame('base64', $rule->scheme->encoding);
	}
}
