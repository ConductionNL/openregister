<?php

/**
 * What a webhooks request asks for: the log page, the log filters and the sent field names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\WebhookRequestParams;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookRequestParams::class)]
final class WebhookRequestParamsTest extends TestCase {

	/**
	 * Parameters of a request carrying these values.
	 *
	 * @param array<string, mixed> $params The request's parameters.
	 */
	private function params(array $params): WebhookRequestParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);

		return new WebhookRequestParams(request: $request);
	}

	public function testThePageDefaultsToFiftyFromTheStart(): void {
		$page = $this->params([])->page();

		$this->assertSame(50, $page->limit);
		$this->assertSame(0, $page->offset);
	}

	public function testThePageReadsLimitAndOffset(): void {
		$page = $this->params(['limit' => '10', 'offset' => '20'])->page();

		$this->assertSame(10, $page->limit);
		$this->assertSame(20, $page->offset);
	}

	public function testTheLogQueryReadsTheWebhookAndThePage(): void {
		$query = $this->params(['webhook_id' => '7', 'limit' => '5', 'offset' => '15'])->logQuery();

		$this->assertSame(7, $query->webhookId);
		$this->assertSame(5, $query->limit);
		$this->assertSame(15, $query->offset);
		$this->assertNull($query->success);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function everyWebhook(): array {
		return ['absent' => [null], 'empty' => [''], 'zero' => ['0']];
	}

	#[DataProvider('everyWebhook')]
	public function testAMissingOrZeroWebhookListsEveryWebhook(mixed $webhookId): void {
		$this->assertNull($this->params(['webhook_id' => $webhookId])->logQuery()->webhookId);
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool|null}>
	 */
	public static function outcomes(): array {
		return [
			'true' => ['true', true],
			'one' => ['1', true],
			'false' => ['false', false],
			'zero' => ['0', false],
			'anything else' => ['maybe', null],
		];
	}

	#[DataProvider('outcomes')]
	public function testTheOutcomeFilterReadsOnlyKnownSpellings(mixed $success, ?bool $expected): void {
		$this->assertSame($expected, $this->params(['success' => $success])->logQuery()->success);
	}

	public function testTheLabelNamesTheSentFieldsButNotTheirValues(): void {
		$label = $this->params(['url' => 'https://secret.example/hook', 'secret' => 's3cr3t'])->withFieldNames(label: 'Webhook creation failed');

		$this->assertSame('Webhook creation failed (fields: url, secret)', $label);
	}
}
