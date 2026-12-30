<?php

/**
 * Records every OpenRegister API request in the request metrics.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use Exception;
use OCA\OpenRegister\Exception\DatabaseConstraintException;
use OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface;
use OCA\OpenRegister\Middleware\Support\RequestMetricsRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Counts each answered request by method, route and status, times it, and counts errors by type.
 *
 * The afterController hook sees every response, also the ones another middleware
 * made out of an exception, so the status is the one the client gets. The
 * duration runs from the request's start (`REQUEST_TIME_FLOAT`) to the
 * controller's answer. The afterException hook only classifies the exception and
 * rethrows it: the response is still made by the middlewares that handle it.
 * Recording never fails a request.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
class RequestMetricsMiddleware extends Middleware {

	/**
	 * The prefix Nextcloud puts before OpenRegister's route names.
	 */
	private const ROUTE_PREFIX = 'openregister.';

	/**
	 * Constructor.
	 *
	 * @param RequestMetricsRequest   $request  The request and the signed-in user it is logged with.
	 * @param RequestMetricsInterface $recorder The request metrics.
	 * @param ITimeFactory            $time     The clock.
	 * @param LoggerInterface         $logger   The logger.
	 */
	public function __construct(
		private readonly RequestMetricsRequest $request,
		private readonly RequestMetricsInterface $recorder,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the answered request, then flush when a flush is due.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The controller method.
	 * @param Response   $response   The response.
	 *
	 * @return Response The same response.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function afterController($controller, $methodName, Response $response): Response {
		$answer = ['status_code' => $response->getStatus(), 'duration_ms' => $this->elapsedMs()];
		$this->recordMetric(route: $this->routeOf(controller: $controller, methodName: (string) $methodName), answer: $answer);
		$this->logAnswer(answer: $answer);

		return $response;
	}//end afterController()

	/**
	 * Record the answered request in the metrics, then flush when a flush is due.
	 *
	 * A metrics failure never reaches the caller: it is logged at debug and the answer stands.
	 *
	 * @param string                                         $route  The route key.
	 * @param array{status_code: int, duration_ms: int|null} $answer The answer's status and duration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function recordMetric(string $route, array $answer): void {
		try {
			$this->recorder->record(
				method: $this->request->method(),
				route: $route,
				status: $answer['status_code'],
				durationMs: $answer['duration_ms']
			);
			$this->recorder->flushIfDue();
		} catch (Throwable $e) {
			$this->logger->debug('[Observability] request metrics not recorded: '.$e->getMessage());
		}
	}//end recordMetric()

	/**
	 * Write the request's log entry: its structured fields, its status and its duration.
	 *
	 * @param array{status_code: int, duration_ms: int|null} $answer The answer's status and duration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
	 */
	private function logAnswer(array $answer): void {
		try {
			$context = [...$this->request->context(), ...$answer];
			$this->logger->info('[OpenRegister] {method} {path} answered {status_code} in {duration_ms} ms', $context);
		} catch (Throwable $e) {
			$this->logger->debug('[Observability] request log entry not written: '.$e->getMessage());
		}
	}//end logAnswer()

	/**
	 * Count the exception by type and rethrow it.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The controller method.
	 * @param Exception  $exception  The exception.
	 *
	 * @return Response Never; the exception is rethrown.
	 *
	 * @throws Exception Always the exception it was given.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function afterException($controller, $methodName, Exception $exception): Response {
		$type = self::errorTypeOf(exception: $exception);
		try {
			$this->recorder->recordError(type: $type);
		} catch (Throwable $e) {
			$this->logger->debug('[Observability] error metric not recorded: '.$e->getMessage());
		}

		if ($type === 'database') {
			$this->logDatabaseError(action: $this->routeOf(controller: $controller, methodName: (string) $methodName), exception: $exception);
		}

		throw $exception;
	}//end afterException()

	/**
	 * Log a database failure at ERROR with its class, message, stack trace and request context.
	 *
	 * A database message can quote the values of the row it refused, so quoted literals are
	 * replaced by `?`, and the stack trace lists frames without their arguments.
	 *
	 * Only database failures are logged here: a validation or other exception is answered as a
	 * client error by the middleware after this one, or logged by Nextcloud when it is not.
	 *
	 * @param string    $action    The route key of the failed action.
	 * @param Exception $exception The exception.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
	 */
	private function logDatabaseError(string $action, Exception $exception): void {
		try {
			$this->logger->error(
				'[OpenRegister] {method} {path} failed: {error_type}',
				$this->errorContext(action: $action, exception: $exception)
			);
		} catch (Throwable $e) {
			$this->logger->debug('[Observability] error log entry not written: '.$e->getMessage());
		}
	}//end logDatabaseError()

	/**
	 * The fields of a database failure's log entry: the request's, the error's without its
	 * quoted literals, and the register, schema and action it failed in.
	 *
	 * @param string    $action    The route key of the failed action.
	 * @param Exception $exception The exception.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
	 */
	private function errorContext(string $action, Exception $exception): array {
		$request = $this->request->context();

		return [
			...$request,
			'error_type' => get_class($exception),
			'error_message' => self::withoutLiterals(message: $exception->getMessage()),
			'stack_trace' => self::traceOf(exception: $exception),
			'context' => ['register' => $request['register'], 'schema' => $request['schema'], 'action' => $action],
		];
	}//end errorContext()

	/**
	 * A message with every quoted literal replaced by `?`.
	 *
	 * @param string $message The message.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
	 */
	public static function withoutLiterals(string $message): string {
		return (string) preg_replace(['/\'(?:[^\'\\\\]|\\\\.)*\'/s', '/"(?:[^"\\\\]|\\\\.)*"/s'], ["'?'", '"?"'], $message);
	}//end withoutLiterals()

	/**
	 * The stack trace of an exception, one `#n file(line): class->function()` frame per line, without arguments.
	 *
	 * @param Throwable $exception The exception.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-structured-logging
	 */
	public static function traceOf(Throwable $exception): string {
		$lines = [];
		foreach ($exception->getTrace() as $index => $frame) {
			$where = '[internal]';
			if (isset($frame['file']) === true) {
				$where = $frame['file'].'('.($frame['line'] ?? 0).')';
			}

			$lines[] = '#'.$index.' '.$where.': '.($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'].'()';
		}

		return implode("\n", $lines);
	}//end traceOf()

	/**
	 * The error type of an exception: `database`, `validation` or `other`.
	 *
	 * Database: Nextcloud's and Doctrine's database exceptions and
	 * OpenRegister's constraint exception, also when wrapped as a previous
	 * exception. Validation: every exception whose class name ends in
	 * `ValidationException` (OpenRegister has several unrelated ones).
	 *
	 * @param Throwable $exception The exception.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public static function errorTypeOf(Throwable $exception): string {
		if (self::hasDatabaseCause(exception: $exception) === true) {
			return 'database';
		}

		if (str_ends_with(get_class($exception), 'ValidationException') === true) {
			return 'validation';
		}

		return 'other';
	}//end errorTypeOf()

	/**
	 * Whether the exception, or any exception in its chain, is a database error.
	 *
	 * @param Throwable $exception The exception.
	 *
	 * @return bool
	 */
	private static function hasDatabaseCause(Throwable $exception): bool {
		for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
			if ($current instanceof \OCP\DB\Exception
				|| $current instanceof \Doctrine\DBAL\Exception
				|| $current instanceof DatabaseConstraintException
			) {
				return true;
			}
		}

		return false;
	}//end hasDatabaseCause()

	/**
	 * The route key: Nextcloud's route name without the app prefix, else `<controller>.<method>`.
	 *
	 * @param Controller $controller The controller.
	 * @param string     $methodName The controller method.
	 *
	 * @return string
	 */
	private function routeOf($controller, string $methodName): string {
		$route = $this->request->routeName();
		if ($route !== null && str_starts_with($route, self::ROUTE_PREFIX) === true) {
			return substr($route, strlen(self::ROUTE_PREFIX));
		}

		$class = get_class($controller);
		$short = substr($class, (int) strrpos($class, '\\') + 1);
		if (str_ends_with($short, 'Controller') === true) {
			$short = substr($short, 0, -strlen('Controller'));
		}

		return lcfirst($short).'.'.$methodName;
	}//end routeOf()

	/**
	 * Milliseconds since the request started, null when the start is unknown.
	 *
	 * @return int|null
	 * @SuppressWarnings(PHPMD.Superglobals) REQUEST_TIME_FLOAT is PHP's own request start; IRequest exposes no start time.
	 */
	private function elapsedMs(): ?int {
		$start = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
		if (is_float($start) === false && is_int($start) === false) {
			return null;
		}

		$now = (float) $this->time->now()->format('U.u');

		return max(0, (int) round(($now - (float) $start) * 1000.0));
	}//end elapsedMs()
}//end class
