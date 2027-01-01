<?php

/**
 * Unit test for RuleRequestParams.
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

use DateTime;
use OCA\OpenRegister\Controller\Support\RuleRequestParams;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Typed reads of the rule controllers' request parameters.
 */
#[CoversClass(RuleRequestParams::class)]
final class RuleRequestParamsTest extends TestCase {

	/**
	 * Parameters read from a request that carries `$params`.
	 *
	 * @param array<string, mixed> $params The request's parameters.
	 *
	 * @return RuleRequestParams
	 */
	private function params(array $params): RuleRequestParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));

		return new RuleRequestParams($request);
	}//end params()

	public function testAPeriodBoundIsReadAsADate(): void {
		$bound = $this->params(['from' => '2026-12-01T08:30:00+01:00'])->periodBound('from');

		$this->assertInstanceOf(DateTime::class, $bound);
		$this->assertSame('2026-12-01T08:30:00+01:00', $bound->format(DATE_ATOM));
	}

	public function testAMissingBlankOrUnreadablePeriodBoundIsNoBound(): void {
		$params = $this->params(['blank' => '  ', 'wrong' => 'not a date', 'list' => ['2026-12-01']]);

		$this->assertNull($params->periodBound('absent'));
		$this->assertNull($params->periodBound('blank'));
		$this->assertNull($params->periodBound('wrong'));
		$this->assertNull($params->periodBound('list'));
	}

	public function testAnArrayParamIsAnsweredOnlyWhenItIsAList(): void {
		$params = $this->params(['ids' => [1, 2], 'name' => 'x']);

		$this->assertSame([1, 2], $params->arrayParam('ids'));
		$this->assertSame([], $params->arrayParam('name'));
		$this->assertSame([], $params->arrayParam('absent'));
		$this->assertSame([1, 2], $params->optionalArrayParam('ids'));
		$this->assertNull($params->optionalArrayParam('name'));
		$this->assertNull($params->optionalArrayParam('absent'));
	}

	public function testAStringParamIsAnsweredOnlyWhenItIsText(): void {
		$params = $this->params(['name' => 'Termijn', 'empty' => '', 'count' => 3]);

		$this->assertSame('Termijn', $params->stringParam('name'));
		$this->assertSame('', $params->stringParam('empty'));
		$this->assertNull($params->stringParam('count'));
		$this->assertNull($params->stringParam('absent'));
	}

	public function testOnlyNonEmptyTextIsFilled(): void {
		$params = $this->params([]);

		$this->assertTrue($params->isFilled('a'));
		$this->assertTrue($params->isFilled(' '));
		$this->assertFalse($params->isFilled(''));
		$this->assertFalse($params->isFilled(null));
		$this->assertFalse($params->isFilled(0));
		$this->assertFalse($params->isFilled(['a']));
	}
}//end class
