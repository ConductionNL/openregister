<?php

/**
 * Tests for TrimmedRequestParam.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\TrimmedRequestParam;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request parameter, or any value, comes back trimmed, or null when it is not a non-blank string.
 */
#[CoversClass(TrimmedRequestParam::class)]
class TrimmedRequestParamTest extends TestCase {

	/**
	 * A string is trimmed; a blank string or a non-string is null.
	 *
	 * @return void
	 */
	public function testValueTrimsStringsAndRefusesTheRest(): void {
		$this->assertSame('abc', TrimmedRequestParam::value('  abc '));
		$this->assertSame('a b', TrimmedRequestParam::value('a b'));
		$this->assertNull(TrimmedRequestParam::value("  \n\t "));
		$this->assertNull(TrimmedRequestParam::value(''));
		$this->assertNull(TrimmedRequestParam::value(null));
		$this->assertNull(TrimmedRequestParam::value(42));
		$this->assertNull(TrimmedRequestParam::value(['abc']));

	}//end testValueTrimsStringsAndRefusesTheRest()

	/**
	 * Read takes the named request parameter through the same rule.
	 *
	 * @return void
	 */
	public function testReadTrimsTheNamedParameter(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['token', null, ' t0k3n '],
				['blank', null, '   '],
				['list', null, ['x']],
			]
		);

		$this->assertSame('t0k3n', TrimmedRequestParam::read($request, 'token'));
		$this->assertNull(TrimmedRequestParam::read($request, 'blank'));
		$this->assertNull(TrimmedRequestParam::read($request, 'list'));

	}//end testReadTrimsTheNamedParameter()
}//end class
