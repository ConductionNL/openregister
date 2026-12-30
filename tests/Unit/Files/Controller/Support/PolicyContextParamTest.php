<?php

/**
 * The policyContext of a call is read as an object or as JSON, and anything else is none.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\PolicyContextParam;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\PolicyContextParam::class)]
class PolicyContextParamTest extends TestCase {

	public static function sent(): array {
		return [
			'an object'    => [['profile' => 'finance'], ['profile' => 'finance']],
			'JSON'         => ['{"requestRef":"woo-2026-118"}', ['requestRef' => 'woo-2026-118']],
			'bad JSON'     => ['{nope', []],
			'a bare value' => [7, []],
			'nothing'      => [[], []],
		];
	}

	#[DataProvider('sent')]
	public function testThePolicyContextIsRead(mixed $sent, array $expected): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('policyContext', [])->willReturn($sent);

		$this->assertSame($expected, (new PolicyContextParam())->from($request));
	}
}
