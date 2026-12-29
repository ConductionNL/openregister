<?php

/**
 * The answer a webhook trigger declares for its caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A webhook trigger may carry `response: {status, headers, body}`. Such a call
 * runs inline and the caller receives the declared answer, built from where the
 * run ended. `body` is a JSONLogic expression over `json` (the first item),
 * `items` (every item's json) and `context`; left out, the body is the first
 * item. A run that fails or does not finish answers 500, never a success.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;

/**
 * Reads, checks and renders a webhook trigger's declared response.
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
 */
final class FlowWebhookResponse {

	/**
	 * The config key a trigger declares its response under.
	 */
	public const KEY = 'response';

	/**
	 * Headers a flow may not set: the server owns them.
	 */
	private const RESERVED_HEADERS = ['content-length', 'transfer-encoding', 'connection', 'set-cookie'];

	/**
	 * The declared response of a trigger config, or null when it declares none.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	public static function declared(array $config): ?array {
		$response = ($config[self::KEY] ?? null);
		if (is_array($response) === false || $response === []) {
			return null;
		}

		return $response;
	}//end declared()

	/**
	 * Refuse a response declaration that could not be answered as written.
	 *
	 * @param array<string, mixed> $response The declared response.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the status or headers are malformed.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	public static function check(array $response): void {
		$status = ($response['status'] ?? 200);
		if (is_int($status) === false || $status < 200 || $status > 599) {
			throw new InvalidArgumentException('A webhook response "status" must be a whole number from 200 to 599.');
		}

		self::checkHeaders(headers: ($response['headers'] ?? []));
	}//end check()

	/**
	 * Refuse response headers that are not an object of header names to text values, or that set a reserved header.
	 *
	 * @param mixed $headers The declared headers.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the headers are malformed or reserved.
	 */
	private static function checkHeaders(mixed $headers): void {
		if (is_array($headers) === false) {
			throw new InvalidArgumentException('A webhook response "headers" must be an object of header names to text values.');
		}

		foreach ($headers as $name => $value) {
			self::checkHeader(name: $name, value: $value);
		}
	}//end checkHeaders()

	/**
	 * Refuses one header that is not a plain name with a text value, or that is reserved.
	 *
	 * @param mixed $name  The header name.
	 * @param mixed $value The header value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the header is malformed or reserved.
	 */
	private static function checkHeader(mixed $name, mixed $value): void {
		if (is_string($name) === false || preg_match('/^[A-Za-z0-9-]+$/D', $name) !== 1 || is_scalar($value) === false) {
			throw new InvalidArgumentException('A webhook response "headers" must be an object of header names to text values.');
		}

		if (in_array(strtolower($name), self::RESERVED_HEADERS, true) === true) {
			throw new InvalidArgumentException(sprintf('A webhook response may not set the "%s" header.', $name));
		}
	}//end checkHeader()

	/**
	 * Refuse a flow that declares a response but would be queued.
	 *
	 * An answer needs the run to finish inside the call, so only a flow whose
	 * execution mode is `sync` may declare one.
	 *
	 * @param Flow $flow The flow being saved.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming the trigger and the conflict.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	public static function refuseOnAsync(Flow $flow): void {
		if (($flow->getExecutionMode() ?? Flow::MODE_ASYNC) === Flow::MODE_SYNC) {
			return;
		}

		foreach (($flow->getNodes() ?? []) as $node) {
			if (self::isWebhookTrigger(node: $node) === true) {
				self::refuseDeclaredResponse(node: $node);
			}
		}
	}//end refuseOnAsync()

	/**
	 * Whether a flow node is a webhook trigger.
	 *
	 * @param mixed $node The node.
	 *
	 * @return bool True for a webhook trigger.
	 *
	 * @phpstan-assert-if-true array<string, mixed> $node
	 */
	private static function isWebhookTrigger(mixed $node): bool {
		return is_array($node) === true && ($node['type'] ?? null) === TriggerWebhookNode::TYPE;
	}//end isWebhookTrigger()

	/**
	 * Refuses a webhook trigger of an asynchronous flow that declares a response.
	 *
	 * @param array<string, mixed> $node The webhook trigger node.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it declares a response.
	 */
	private static function refuseDeclaredResponse(array $node): void {
		if (self::declared(config: (array)($node['config'] ?? [])) !== null) {
			throw new InvalidArgumentException(
				sprintf(
					'The webhook trigger "%s" declares a response, but the flow runs asynchronously, so the caller would '
						. 'never receive it. Set the flow\'s execution mode to "sync", or remove the response.',
					(string)($node['id'] ?? '')
				)
			);
		}
	}//end refuseDeclaredResponse()

	/**
	 * The answer to the caller for a run that ended.
	 *
	 * @param array<string, mixed> $response The declared response.
	 * @param FlowRun              $run      The run, after it was advanced inline.
	 *
	 * @return array{status: int, headers: array<string, string>, body: mixed}
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	public static function render(array $response, FlowRun $run): array {
		// `stopped` is how a run that reaches an end node finishes: deliberate, not an error.
		if (in_array($run->getStatus(), [FlowRun::STATUS_COMPLETED, FlowRun::STATUS_STOPPED], true) === false) {
			return self::failed(run: $run);
		}

		return [
			'status'  => (int)($response['status'] ?? 200),
			'headers' => self::headersOf(response: $response),
			'body'    => self::bodyOf(response: $response, run: $run),
		];
	}//end render()

	/**
	 * The response body: the configured body expression over the run's items, or the first item's JSON.
	 *
	 * @param array   $response The trigger's response configuration.
	 * @param FlowRun $run      The finished run.
	 *
	 * @return mixed The body.
	 */
	private static function bodyOf(array $response, FlowRun $run): mixed {
		$items = array_values(array_filter(($run->getItems() ?? []), 'is_array'));
		$jsons = array_map(static fn (array $item): array => (array)($item[FlowItems::JSON] ?? []), $items);
		if (array_key_exists('body', $response) === false) {
			return ($jsons[0] ?? []);
		}

		$document = (new FlowExpression())->documentFor(
			item: ($items[0] ?? []),
			options: new FlowExpressionDataOptions(itemCount: count($items), context: ($run->getContext() ?? []))
		);
		$document['items'] = $jsons;
		return (new FlowExpression())->evaluate($response['body'], $document);
	}//end bodyOf()

	/**
	 * The configured response headers, as strings.
	 *
	 * @param array $response The trigger's response configuration.
	 *
	 * @return array<string, string> The headers.
	 */
	private static function headersOf(array $response): array {
		$headers = [];
		foreach ((array)($response['headers'] ?? []) as $name => $value) {
			$headers[(string)$name] = (string)$value;
		}

		return $headers;
	}//end headersOf()

	/**
	 * The answer for a run that did not complete: an error status, never an empty success.
	 *
	 * @param FlowRun|null $run The run, or null when it could not be advanced at all.
	 *
	 * @return array{status: int, headers: array<string, string>, body: mixed}
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	public static function failed(?FlowRun $run): array {
		$body = ['error' => 'The flow did not finish.'];
		if ($run !== null) {
			$body['runId'] = (string)$run->getUuid();
			$body['status'] = (string)$run->getStatus();
		}

		return ['status' => 500, 'headers' => [], 'body' => $body];
	}//end failed()
}//end class
