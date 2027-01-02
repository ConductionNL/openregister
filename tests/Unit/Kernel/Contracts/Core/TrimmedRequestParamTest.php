<?php

/**
 * Unit test for TrimmedRequestParam.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\TrimmedRequestParam;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request parameter read as trimmed, non-empty text.
 */
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\TrimmedRequestParam::class)]
class TrimmedRequestParamTest extends TestCase {
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default);
		return $request;
	}

	public function testTextIsTrimmed(): void {
		$this->assertSame('main', TrimmedRequestParam::read($this->request(['branch' => "  main\n"]), 'branch'));
	}

	public function testBlankAbsentOrNonTextIsNull(): void {
		$request = $this->request(['blank' => '   ', 'number' => 5, 'list' => ['a']]);

		$this->assertNull(TrimmedRequestParam::read($request, 'blank'));
		$this->assertNull(TrimmedRequestParam::read($request, 'number'));
		$this->assertNull(TrimmedRequestParam::read($request, 'list'));
		$this->assertNull(TrimmedRequestParam::read($request, 'missing'));
	}

	public function testTheFormerNameStillReads(): void {
		$former = 'OCA\\OpenRegister\\Controller\\Support\\TrimmedRequestParam';

		$this->assertTrue(class_exists($former));
		$this->assertSame('x', $former::read($this->request(['q' => ' x ']), 'q'));
	}

	public function testAnyValueIsTrimmedOrNull(): void {
		$this->assertSame('abc', TrimmedRequestParam::value('  abc '));
		$this->assertSame('a b', TrimmedRequestParam::value('a b'));
		$this->assertNull(TrimmedRequestParam::value("  \n\t "));
		$this->assertNull(TrimmedRequestParam::value(''));
		$this->assertNull(TrimmedRequestParam::value(null));
		$this->assertNull(TrimmedRequestParam::value(42));
		$this->assertNull(TrimmedRequestParam::value(['abc']));
	}
}
