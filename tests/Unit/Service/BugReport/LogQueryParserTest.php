<?php

/**
 * Tests for LogQueryParser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BugReport
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BugReport;

use InvalidArgumentException;
use OCA\OpenRegister\Service\BugReport\LogQuery;
use OCA\OpenRegister\Service\BugReport\LogQueryParser;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LogQueryParser::class)]
#[UsesClass(LogQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class LogQueryParserTest extends TestCase {

	/**
	 * Parse a request carrying the given query parameters.
	 *
	 * @param array<string, mixed> $params The parameters
	 *
	 * @return LogQuery The query
	 */
	private function parse(array $params): LogQuery {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);

		return (new LogQueryParser())->parse(request: $request);
	}//end parse()

	/**
	 * Without parameters the window is 15 minutes and the limit 50.
	 *
	 * @return void
	 */
	public function testParseWithoutParametersUsesTheDefaults(): void {
		$query = $this->parse(params: []);

		$this->assertSame(expected: [], actual: $query->requestIds);
		$this->assertSame(expected: 15, actual: $query->minutes);
		$this->assertSame(expected: 50, actual: $query->limit);
	}//end testParseWithoutParametersUsesTheDefaults()

	/**
	 * Request ids without minutes apply no time window; duplicates collapse.
	 *
	 * @return void
	 */
	public function testParseRequestIdsWithoutMinutesHasNoWindow(): void {
		$query = $this->parse(params: ['requestIds' => 'abc123, XYZ789,abc123']);

		$this->assertSame(expected: ['abc123', 'XYZ789'], actual: $query->requestIds);
		$this->assertNull(actual: $query->minutes);
	}//end testParseRequestIdsWithoutMinutesHasNoWindow()

	/**
	 * Minutes and limit above their caps are capped at 60 and 200.
	 *
	 * @return void
	 */
	public function testParseCapsMinutesAndLimit(): void {
		$query = $this->parse(params: ['minutes' => '900', 'limit' => '5000']);

		$this->assertSame(expected: 60, actual: $query->minutes);
		$this->assertSame(expected: 200, actual: $query->limit);
	}//end testParseCapsMinutesAndLimit()

	/**
	 * Invalid parameters and the error code each one raises.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function invalidParameters(): array {
		return [
			'request id with a dash'  => [['requestIds' => 'abc-123'], 'invalid_request_ids'],
			'request id with a quote' => [['requestIds' => "abc'or"], 'invalid_request_ids'],
			'empty id in the list'    => [['requestIds' => 'abc,,def'], 'invalid_request_ids'],
			'twenty-one ids'          => [['requestIds' => implode(',', array_map(static fn (int $n): string => 'id'.$n, range(1, 21)))], 'invalid_request_ids'],
			'id over 64 characters'   => [['requestIds' => str_repeat('a', 65)], 'invalid_request_ids'],
			'negative minutes'        => [['minutes' => '-5'], 'invalid_number'],
			'zero limit'              => [['limit' => '0'], 'invalid_number'],
			'text limit'              => [['limit' => 'all'], 'invalid_number'],
			'request ids as a list'   => [['requestIds' => ['abc']], 'invalid_parameter'],
		];
	}//end invalidParameters()

	/**
	 * Each invalid parameter is refused with its error code.
	 *
	 * @param array<string, mixed> $params The parameters
	 * @param string               $code   The expected error code
	 *
	 * @return void
	 */
	#[DataProvider('invalidParameters')]
	public function testParseRefusesInvalidParameters(array $params, string $code): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $code);

		$this->parse(params: $params);
	}//end testParseRefusesInvalidParameters()
}//end class
