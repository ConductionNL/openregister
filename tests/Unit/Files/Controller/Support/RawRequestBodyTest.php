<?php

/**
 * RawRequestBodyTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\RawRequestBody;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\RawRequestBody::class)]
class RawRequestBodyTest extends TestCase {

	/**
	 * A request without a body (the CLI has none on php://input) reads as an empty part, whatever the bound.
	 *
	 * @return void
	 */
	public function testARequestWithoutABodyReadsAsEmpty(): void {
		$body = new RawRequestBody();

		$this->assertSame('', $body->read(maxBytes: 0));
		$this->assertSame('', $body->read(maxBytes: 1024));
	}//end testARequestWithoutABodyReadsAsEmpty()
}//end class
