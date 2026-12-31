<?php

/**
 * Unit test for RequestIntParam.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RequestIntParam;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An optional integer request parameter.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RequestIntParam::class)]
class RequestIntParamTest extends TestCase {
	private function reader(array $params): RequestIntParam {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($params[$name] ?? null));
		return new RequestIntParam($request);
	}

	public function testANumericValueIsReadAsAnInteger(): void {
		$reader = $this->reader(['_limit' => '20', '_offset' => 5, 'ratio' => '2.9']);
		$this->assertSame(20, $reader->read('_limit'));
		$this->assertSame(5, $reader->read('_offset'));
		$this->assertSame(2, $reader->read('ratio'));
	}

	public function testAnAbsentOrNonNumericValueIsNull(): void {
		$reader = $this->reader(['_limit' => 'all', '_offset' => '']);
		$this->assertNull($reader->read('_limit'));
		$this->assertNull($reader->read('_offset'));
		$this->assertNull($reader->read('_page'));
	}
}
