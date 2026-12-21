<?php

/**
 * Characterisation tests for the small decisions WebhookService makes about one delivery:
 * which status a failed request counts with, which statuses count as the receiver's failure,
 * and which arguments dispatchEvent() refuses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use InvalidArgumentException;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookReceiverBreaker;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The status, failure and event helpers of WebhookService.
 */
class WebhookServiceOutcomeHelpersTest extends TestCase {

	/**
	 * Call one private static helper of WebhookService or its WebhookReceiverBreaker.
	 *
	 * @param string $method    The helper.
	 * @param array  $arguments Its named arguments.
	 *
	 * @return mixed What it returned.
	 */
	private static function call(string $method, array $arguments): mixed {
		// The breaker's outcome helpers moved to WebhookReceiverBreaker; eventFrom stays on WebhookService.
		$class = WebhookService::class;
		if ($method !== 'eventFrom') {
			$class = WebhookReceiverBreaker::class;
		}

		$reflection = new ReflectionMethod($class, $method);
		return $reflection->invokeArgs(null, $arguments);
	}//end call()

	/**
	 * A RequestException with a response counts with that response's status.
	 *
	 * @return void
	 */
	public function testARequestExceptionCountsWithItsResponseStatus(): void {
		$request   = new GuzzleRequest('POST', 'https://93.184.216.34/hook');
		$exception = new RequestException('Bad gateway', $request, new GuzzleResponse(502));

		$this->assertSame(502, self::call('failureStatus', ['exception' => $exception]));
	}//end testARequestExceptionCountsWithItsResponseStatus()

	/**
	 * A RequestException without a response, and a ConnectException, count with status 0.
	 *
	 * @return void
	 */
	public function testAFailureWithoutAResponseCountsWithStatusZero(): void {
		$request = new GuzzleRequest('POST', 'https://93.184.216.34/hook');

		$this->assertSame(0, self::call('failureStatus', ['exception' => new RequestException('No answer', $request)]));
		$this->assertSame(0, self::call('failureStatus', ['exception' => new ConnectException('Refused', $request)]));
	}//end testAFailureWithoutAResponseCountsWithStatusZero()

	/**
	 * The statuses and whether each is the receiver's failure.
	 *
	 * @return array<string, array{int, bool}>
	 */
	public static function statuses(): array {
		return [
			'no status' => [0, true],
			'200'       => [200, false],
			'404'       => [404, false],
			'428'       => [428, false],
			'429'       => [429, true],
			'499'       => [499, false],
			'500'       => [500, true],
			'503'       => [503, true],
		];
	}//end statuses()

	/**
	 * No status, a 5xx and a 429 are the receiver's failure; any other answer is a success.
	 *
	 * @param int  $status  The response status.
	 * @param bool $failure Whether it is the receiver's failure.
	 *
	 * @return void
	 */
	#[DataProvider('statuses')]
	public function testWhichStatusesAreTheReceiversFailure(int $status, bool $failure): void {
		$this->assertSame($failure, self::call('isReceiverFailure', ['statusCode' => $status]));
	}//end testWhichStatusesAreTheReceiversFailure()

	/**
	 * A name and a payload make the event.
	 *
	 * @return void
	 */
	public function testANameAndAPayloadMakeTheEvent(): void {
		$event = self::call('eventFrom', ['eventName' => 'SomeEvent', 'payload' => ['a' => 1]]);

		$this->assertInstanceOf(WebhookEvent::class, $event);
		$this->assertSame('SomeEvent', $event->name);
		$this->assertSame(['a' => 1], $event->payload);
	}//end testANameAndAPayloadMakeTheEvent()

	/**
	 * A missing name or payload is refused.
	 *
	 * @return array<string, array{mixed, mixed}>
	 */
	public static function refusedArguments(): array {
		return [
			'no name'        => [null, ['a' => 1]],
			'no payload'     => ['SomeEvent', null],
			'string payload' => ['SomeEvent', 'not an array'],
		];
	}//end refusedArguments()

	/**
	 * Anything but a string name and an array payload is refused.
	 *
	 * @param mixed $eventName The event name given.
	 * @param mixed $payload   The payload given.
	 *
	 * @return void
	 */
	#[DataProvider('refusedArguments')]
	public function testAMissingNameOrPayloadIsRefused(mixed $eventName, mixed $payload): void {
		$this->expectException(InvalidArgumentException::class);
		self::call('eventFrom', ['eventName' => $eventName, 'payload' => $payload]);
	}//end testAMissingNameOrPayloadIsRefused()
}//end class
