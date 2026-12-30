<?php

/**
 * Tests for RuleRequestParams: typed values out of a rules request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/format-validators/spec.md#requirement-user-datetime-input-is-normalised-centrally
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Controller\Support\RuleRequestParams;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RuleRequestParams::class)]
#[UsesClass(DateTimeNormalizer::class)]
final class RuleRequestParamsTest extends TestCase {

	/**
	 * The reader over a request with these parameters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return RuleRequestParams
	 */
	private function params(array $params): RuleRequestParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name): mixed => ($params[$name] ?? null));

		return new RuleRequestParams(request: $request, dates: new \OCA\OpenRegister\Service\DateTimeNormalizer(new \Psr\Log\NullLogger()));
	}//end params()

	/**
	 * A readable period bound becomes that moment.
	 *
	 * @return void
	 */
	public function testAReadableBoundIsThatMoment(): void {
		$bound = $this->params(['from' => '2026-10-05T12:30:00+02:00'])->periodBound('from');

		$this->assertInstanceOf(DateTime::class, $bound);
		$this->assertSame('2026-10-05T12:30:00+02:00', $bound->format(DATE_ATOM));
	}//end testAReadableBoundIsThatMoment()

	/**
	 * An absent, blank, non-string or unreadable bound is no bound.
	 *
	 * @return void
	 */
	public function testAnUnusableBoundIsNoBound(): void {
		$reader = $this->params(['blank' => '  ', 'list' => ['2026-10-05'], 'bad' => 'not a moment at all']);

		foreach (['absent', 'blank', 'list', 'bad'] as $name) {
			$this->assertNull($reader->periodBound($name), $name);
		}
	}//end testAnUnusableBoundIsNoBound()

	/**
	 * The array and string readers take only their own type.
	 *
	 * @return void
	 */
	public function testTypedReadersTakeOnlyTheirType(): void {
		$reader = $this->params(['ids' => ['a', 'b'], 'name' => 'x']);

		$this->assertSame(['a', 'b'], $reader->arrayParam('ids'));
		$this->assertSame([], $reader->arrayParam('name'));
		$this->assertNull($reader->optionalArrayParam('name'));
		$this->assertSame('x', $reader->stringParam('name'));
		$this->assertNull($reader->stringParam('ids'));
		$this->assertTrue($reader->isFilled('x'));
		$this->assertFalse($reader->isFilled(''));
	}//end testTypedReadersTakeOnlyTheirType()
}//end class
