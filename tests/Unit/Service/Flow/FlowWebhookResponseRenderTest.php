<?php

/**
 * Direct test of a webhook trigger's declared response: reading, checking and rendering it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins FlowWebhookResponse::declared(), check(), render() and failed().
 */
class FlowWebhookResponseRenderTest extends TestCase {

	/**
	 * A run in the given status carrying the given item data.
	 *
	 * @param string                           $status The run status.
	 * @param array<int, array<string, mixed>> $jsons  The items' data.
	 *
	 * @return FlowRun The run.
	 */
	private static function flowRun(string $status, array $jsons = []): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);
		$run->setItems(array_map(static fn (array $json): array => ['json' => $json], $jsons));

		return $run;
	}//end flowRun()

	/**
	 * Only a non-empty `response` array is a declaration.
	 *
	 * @return void
	 */
	public function testDeclared(): void {
		$this->assertNull(FlowWebhookResponse::declared(config: []));
		$this->assertNull(FlowWebhookResponse::declared(config: ['response' => []]));
		$this->assertNull(FlowWebhookResponse::declared(config: ['response' => 'yes']));
		$this->assertSame(['status' => 201], FlowWebhookResponse::declared(config: ['response' => ['status' => 201]]));
	}//end testDeclared()

	/**
	 * Responses check() accepts.
	 *
	 * @return array<string, array{array}>
	 */
	public static function accepted(): array {
		return [
			'empty (defaults)' => [[]],
			'lowest status' => [['status' => 200]],
			'highest status' => [['status' => 599]],
			'headers' => [['headers' => ['X-Case-Id' => 'abc', 'Retry-After' => 30, 'X-Flag' => true]]],
		];
	}//end accepted()

	/**
	 * A response within the rules passes.
	 *
	 * @param array $response The declared response.
	 *
	 * @return void
	 */
	#[DataProvider('accepted')]
	public function testAccepted(array $response): void {
		FlowWebhookResponse::check(response: $response);
		$this->addToAssertionCount(1);
	}//end testAccepted()

	/**
	 * Responses check() refuses.
	 *
	 * @return array<string, array{array}>
	 */
	public static function refused(): array {
		return [
			'status 199' => [['status' => 199]],
			'status 600' => [['status' => 600]],
			'status as text' => [['status' => '201']],
			'headers not an object' => [['headers' => 'X-A: 1']],
			'header name with a space' => [['headers' => ['X A' => '1']]],
			'header name with a colon' => [['headers' => ['X-A:' => '1']]],
			'numeric header name' => [['headers' => ['1']]],
			'header value an array' => [['headers' => ['X-A' => ['1']]]],
			'header value null' => [['headers' => ['X-A' => null]]],
			'Set-Cookie' => [['headers' => ['Set-Cookie' => 'a=b']]],
			'content-length any case' => [['headers' => ['CONTENT-LENGTH' => '3']]],
			'Transfer-Encoding' => [['headers' => ['Transfer-Encoding' => 'chunked']]],
			'Connection' => [['headers' => ['Connection' => 'close']]],
		];
	}//end refused()

	/**
	 * A response outside the rules is refused.
	 *
	 * @param array $response The declared response.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testRefused(array $response): void {
		$this->expectException(InvalidArgumentException::class);
		FlowWebhookResponse::check(response: $response);
	}//end testRefused()

	/**
	 * Without a body template the first item's data is the body; status
	 * defaults to 200 and header values become text.
	 *
	 * @return void
	 */
	public function testRenderACompletedRun(): void {
		$rendered = FlowWebhookResponse::render(
			response: ['headers' => ['X-Count' => 2, 'X-Ok' => true]],
			run: self::flowRun(FlowRun::STATUS_COMPLETED, [['id' => 'a'], ['id' => 'b']])
		);

		$this->assertSame(['status' => 200, 'headers' => ['X-Count' => '2', 'X-Ok' => '1'], 'body' => ['id' => 'a']], $rendered);
	}//end testRenderACompletedRun()

	/**
	 * A run stopped at an end node renders like a completed one; no items is an empty body.
	 *
	 * @return void
	 */
	public function testRenderAStoppedRunWithoutItems(): void {
		$rendered = FlowWebhookResponse::render(response: ['status' => 202], run: self::flowRun(FlowRun::STATUS_STOPPED));

		$this->assertSame(['status' => 202, 'headers' => [], 'body' => []], $rendered);
	}//end testRenderAStoppedRunWithoutItems()

	/**
	 * Run statuses that did not finish.
	 *
	 * @return array<string, array{string}>
	 */
	public static function unfinished(): array {
		return [
			'failed' => [FlowRun::STATUS_FAILED],
			'running' => [FlowRun::STATUS_RUNNING],
			'queued' => [FlowRun::STATUS_QUEUED],
			'suspended' => [FlowRun::STATUS_SUSPENDED],
		];
	}//end unfinished()

	/**
	 * A run that did not finish answers 500 naming the run, whatever was declared.
	 *
	 * @param string $status The run status.
	 *
	 * @return void
	 */
	#[DataProvider('unfinished')]
	public function testRenderAnUnfinishedRun(string $status): void {
		$rendered = FlowWebhookResponse::render(
			response: ['status' => 201, 'headers' => ['X-A' => '1']],
			run: self::flowRun($status, [['id' => 'a']])
		);

		$this->assertSame(
			['status' => 500, 'headers' => [], 'body' => ['error' => 'The flow did not finish.', 'runId' => 'run-1', 'status' => $status]],
			$rendered
		);
	}//end testRenderAnUnfinishedRun()

	/**
	 * Without a run, failed() says only that the flow did not finish.
	 *
	 * @return void
	 */
	public function testFailedWithoutARun(): void {
		$this->assertSame(
			['status' => 500, 'headers' => [], 'body' => ['error' => 'The flow did not finish.']],
			FlowWebhookResponse::failed(run: null)
		);
	}//end testFailedWithoutARun()
	/**
	 * A body template is evaluated over the first item, the item count, the run's context and every item's data.
	 *
	 * @return void
	 */
	public function testRenderABodyTemplate(): void {
		$run = self::flowRun(FlowRun::STATUS_COMPLETED, [['id' => 'a', 'n' => 1], ['id' => 'b', 'n' => 2]]);
		$run->setContext(['caseId' => 'Z-7']);

		$rendered = FlowWebhookResponse::render(
			response: [
				'body' => [
					'first' => ['var' => 'json.id'],
					'count' => ['var' => 'itemCount'],
					'case' => ['var' => 'context.caseId'],
					'second' => ['var' => 'items.1.n'],
				],
			],
			run: $run
		);

		$this->assertSame(['first' => 'a', 'count' => 2, 'case' => 'Z-7', 'second' => 2], $rendered['body']);
	}//end testRenderABodyTemplate()
}//end class
