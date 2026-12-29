<?php

/**
 * Unit tests for BearerHeader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Consumer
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

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Exception\AuthenticationException;
use OCA\OpenRegister\Service\Consumer\BearerHeader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only a non-empty Bearer value passes.
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */
#[CoversClass(BearerHeader::class)]
class BearerHeaderTest extends TestCase {

	public function testABearerTokenPasses(): void {
		(new BearerHeader(header: 'Bearer abc'))->assertPresent();
		$this->addToAssertionCount(1);
	}

	public function testAnotherMethodIsRefused(): void {
		$this->expectException(AuthenticationException::class);
		$this->expectExceptionMessage('Invalid method');
		(new BearerHeader(header: 'Basic abc'))->assertPresent();
	}

	public function testAnEmptyTokenIsRefused(): void {
		$this->expectException(AuthenticationException::class);
		$this->expectExceptionMessage('Invalid token');
		(new BearerHeader(header: 'Bearer   '))->assertPresent();
	}
}//end class
