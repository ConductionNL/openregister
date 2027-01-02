<?php

/**
 * CodeRunnerClient: reaches the flow-code-runner ExApp through AppAPI.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\App\IAppManager;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs authored code in the `flow-code-runner` ExApp.
 *
 * In the shape of AnonymisationBackendService: AppAPI's PublicFunctions is
 * resolved lazily, so OpenRegister carries no hard dependency on AppAPI, and
 * ExApps reject unsigned requests, so a plain HTTP call would not reach it.
 * The health answer is cached for a minute, because the node catalogue asks
 * on every palette load.
 *
 * NO AUTHORED CODE RUNS HERE. This class sends the source to a separate
 * container and reads back items; there is no evaluation path in PHP.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */
final class CodeRunnerClient implements CodeRunnerClientInterface {

	/**
	 * The AppAPI app id.
	 */
	private const APP_API = 'app_api';

	/**
	 * Seconds a run request waits beyond the code's own time limit.
	 */
	private const RUN_TIMEOUT_MARGIN_SECONDS = 5;

	/**
	 * AppAPI's public entry point, named as a string so it is optional.
	 */
	private const PUBLIC_FUNCTIONS = 'OCA\\AppAPI\\PublicFunctions';

	/**
	 * Cache key of the health answer.
	 */
	private const HEALTH_KEY = 'health';

	/**
	 * How long a health answer is trusted, in seconds.
	 */
	private const HEALTH_TTL = 60;

	/**
	 * The health answer cache, or null when no cache backend is available.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager   Whether AppAPI and the runner are enabled.
	 * @param ContainerInterface $container    Resolves AppAPI's PublicFunctions when it is installed.
	 * @param ICacheFactory      $cacheFactory For the cached health answer.
	 * @param LoggerInterface    $logger       For runner failures.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
		try {
			$this->cache = $cacheFactory->createDistributed('openregister_code_runner');
		} catch (Throwable $e) {
			$this->logger->warning('[CodeRunnerClient] cache backend unavailable: ' . $e->getMessage());
			$this->cache = null;
		}

	}//end __construct()

	/**
	 * Whether the runner is installed, enabled and answers its health check.
	 *
	 * @return bool Whether code steps can run.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-without-the-runner-the-code-step-is-hidden-and-refused
	 */
	#[\Override]
	public function isAvailable(): bool {
		$cached = $this->cache?->get(self::HEALTH_KEY);
		if ($cached === '1' || $cached === '0') {
			return $cached === '1';
		}

		$healthy = $this->probe();
		$flag = '0';
		if ($healthy === true) {
			$flag = '1';
		}

		$this->cache?->set(self::HEALTH_KEY, $flag, self::HEALTH_TTL);

		return $healthy;

	}//end isAvailable()

	/**
	 * Run one call in the runner.
	 *
	 * @param CodeRun $run The source, mode, items and limits.
	 *
	 * @return CodeRunAnswer The items the code returned, with the runner's log lines.
	 *
	 * @throws CodeRunFailedException When the runner is absent, refuses, or the code fails.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	#[\Override]
	public function run(CodeRun $run): CodeRunAnswer {
		// AppAPI cuts a request at 3 s unless told otherwise; the runner itself
		// stops the code at its limit, so wait that long plus a margin.
		$timeout = ((int)ceil($run->limits->timeoutMs / 1000) + self::RUN_TIMEOUT_MARGIN_SECONDS);
		$params   = $run->toRequest();
		$response = $this->request(
			route: '/run',
			send: static fn ($api): mixed => $api->exAppRequest(self::APP_ID, '/run', null, 'POST', $params, ['timeout' => $timeout])
		);
		if ($response === null) {
			throw CodeRunFailedException::withLogs(
				message: sprintf('The code step needs the %s ExApp, which is not installed, not enabled or not answering.', self::APP_ID)
			);
		}

		return $this->answerOf(response: $response);

	}//end run()

	/**
	 * Ask the runner's health route.
	 *
	 * @return bool Whether it answered 2xx.
	 */
	private function probe(): bool {
		$response = $this->request(
			route: '/health',
			send: static fn ($api): mixed => $api->exAppRequest(self::APP_ID, '/health', null, 'GET', [])
		);
		if ($response === null) {
			return false;
		}

		$status = $response->getStatusCode();

		return $status >= 200 && $status < 300;

	}//end probe()

	/**
	 * Send one signed request to the runner, or null when it cannot be reached.
	 *
	 * The caller makes the call itself, so the method, parameters and AppAPI options
	 * (such as `timeout` in seconds) stay where they are chosen.
	 *
	 * @param string   $route The runner route, for the log lines.
	 * @param callable $send  Makes the call on AppAPI's public functions and returns what it answered.
	 *
	 * @return IResponse|null The response, or null when AppAPI, the runner or the request is not there.
	 */
	private function request(string $route, callable $send): ?IResponse {
		if ($this->appApiPresent() === false) {
			return null;
		}

		$sent = $this->sendThroughRunner(route: $route, send: $send);
		if ($sent === null) {
			return null;
		}

		return $this->responseOrNull(route: $route, response: $sent['response']);

	}//end request()

	/**
	 * Make the call through the enabled runner, logging a call that throws.
	 *
	 * @param string   $route The runner route, for the log line.
	 * @param callable $send  Makes the call on AppAPI's public functions and returns what it answered.
	 *
	 * @return array{response: mixed}|null What the call answered, or null when the runner is not enabled or the call threw.
	 */
	private function sendThroughRunner(string $route, callable $send): ?array {
		try {
			$publicFunctions = $this->enabledRunner();
			if ($publicFunctions === null) {
				return null;
			}

			return ['response' => $send($publicFunctions)];
		} catch (Throwable $e) {
			$this->logger->error('[CodeRunnerClient] request to ' . self::APP_ID . $route . ' failed: ' . $e->getMessage());
			return null;
		}

	}//end sendThroughRunner()

	/**
	 * Whether AppAPI is enabled and its public functions class is loadable.
	 *
	 * @return bool
	 */
	private function appApiPresent(): bool {
		return $this->appManager->isEnabledForUser(self::APP_API) === true
			&& class_exists(self::PUBLIC_FUNCTIONS) === true;

	}//end appApiPresent()

	/**
	 * AppAPI's public functions when the runner ExApp is enabled, else null.
	 *
	 * An ExApp lives in AppAPI's own table, not in Nextcloud's app list,
	 * so IAppManager never reports it enabled; ask AppAPI instead.
	 *
	 * @return mixed AppAPI's PublicFunctions, or null.
	 */
	private function enabledRunner(): mixed {
		$publicFunctions = $this->container->get(self::PUBLIC_FUNCTIONS);
		if ((bool)($publicFunctions->getExApp(self::APP_ID)['enabled'] ?? false) === false) {
			return null;
		}

		return $publicFunctions;

	}//end enabledRunner()

	/**
	 * The response when AppAPI gave one; an array (AppAPI's error signal) is logged and gives null.
	 *
	 * @param string $route    The runner route, for the log line.
	 * @param mixed  $response What AppAPI answered.
	 *
	 * @return IResponse|null
	 */
	private function responseOrNull(string $route, mixed $response): ?IResponse {
		if (($response instanceof IResponse) === true) {
			return $response;
		}

		$error = 'unknown';
		if (is_array($response) === true) {
			$error = (string)($response['error'] ?? 'unknown');
		}

		$this->logger->error('[CodeRunnerClient] ' . self::APP_ID . $route . ' error: ' . $error);
		return null;

	}//end responseOrNull()

	/**
	 * Read the runner's answer to `POST /run`.
	 *
	 * @param IResponse $response The runner's response.
	 *
	 * @return CodeRunAnswer The items and log lines.
	 *
	 * @throws CodeRunFailedException When the code failed, or the answer is not one the runner gives.
	 */
	private function answerOf(IResponse $response): CodeRunAnswer {
		$status = $response->getStatusCode();
		$data   = self::bodyOf(response: $response);

		$logs = array_values(array_filter((array)($data['logs'] ?? []), 'is_scalar'));
		if (isset($data['error']) === true) {
			throw CodeRunFailedException::withLogs(message: sprintf('The code step failed: %s', (string)$data['error']), logs: $logs);
		}

		self::checkItems(status: $status, items: ($data['items'] ?? null), logs: $logs);

		return new CodeRunAnswer(items: $data['items'], logs: array_map('strval', $logs), durationMs: (int)($data['durationMs'] ?? 0));

	}//end answerOf()

	/**
	 * The code runner's JSON body, decoded.
	 *
	 * @param IResponse $response The code runner's response.
	 *
	 * @return array<string, mixed> The decoded body.
	 *
	 * @throws CodeRunFailedException When the body is not a JSON object.
	 */
	private static function bodyOf(IResponse $response): array {
		$body = $response->getBody();
		$data = null;
		if (is_string($body) === true) {
			$data = json_decode($body, true);
		}

		if (is_array($data) === false) {
			throw CodeRunFailedException::withLogs(message: sprintf('The code runner answered HTTP %d without a readable body.', $response->getStatusCode()));
		}

		return $data;
	}//end bodyOf()

	/**
	 * Refuse an answer that is not a success carrying a list of objects.
	 *
	 * @param int               $status The HTTP status.
	 * @param mixed             $items  The answer's `items`.
	 * @param array<int, mixed> $logs   The runner's log lines, carried on the refusal.
	 *
	 * @return void
	 *
	 * @throws CodeRunFailedException When the status is not 2xx, the items are not a list, or an item is not an object.
	 *
	 * @psalm-assert list<array<mixed>> $items
	 */
	private static function checkItems(int $status, mixed $items, array $logs): void {
		if (self::isSuccessList(status: $status, items: $items) === false) {
			throw CodeRunFailedException::withLogs(message: sprintf('The code runner answered HTTP %d without a list of items.', $status), logs: $logs);
		}

		foreach ($items as $item) {
			if (is_array($item) === false) {
				throw CodeRunFailedException::withLogs(message: 'The code returned an item that is not an object.', logs: $logs);
			}
		}
	}//end checkItems()

	/**
	 * Whether the status is 2xx and the items are a list.
	 *
	 * @param int   $status The HTTP status.
	 * @param mixed $items  The answer's `items`.
	 *
	 * @return bool
	 */
	private static function isSuccessList(int $status, mixed $items): bool {
		return $status >= 200 && $status < 300 && is_array($items) === true && array_is_list($items) === true;
	}//end isSuccessList()
}//end class
