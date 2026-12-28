<?php

/**
 * HandlesExceptionsTrait
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Trait;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Shared exception-handling helper for controllers.
 *
 * SEC-CTRL-7: prevents pervasive exception-message disclosure on HTTP 500
 * responses. Internal exception messages (stack-trace adjacent, SQL fragments,
 * file paths) must never be echoed to the client. This trait logs the real
 * exception server-side and returns a generic envelope to the caller.
 *
 * Two entry points:
 *
 *   - {@see errorResponse()} — legacy helper, ONLY for genuine 500 (internal
 *     error) paths. Behaviour unchanged for its existing consumers.
 *   - {@see handleApiException()} — the ADR-051 typed exception→HTTP-status
 *     translation with the ADR-050 `{message, error}` error envelope
 *     (published fleet-wide as the AppHost exception-translation consumable,
 *     ADR-066). Typed 4xx/5xx shapes keep their intentional, user-facing
 *     message; anything untyped falls through to a generic, leak-safe 500
 *     whose detail is written to the server log only.
 *
 * @category Controller
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */
trait HandlesExceptionsTrait {
	/**
	 * Translate a caught throwable into the ADR-050/ADR-051 JSON error response.
	 *
	 * Typed map (tasks.md 1.2 / ADR-051):
	 *   - not-found shapes                → 404
	 *   - forbidden shapes, archival      → 403
	 *   - validation shapes               → 422 (typed) / 400 (InvalidArgumentException)
	 *   - conflict shapes                 → 409
	 *   - append-only shapes              → 405
	 *   - foundation/config unavailable   → 503
	 *   - anything else                   → 500 with a generic body; the real
	 *     message is logged server-side only (leak-safe).
	 *
	 * Envelope (ADR-050): `{message, error}` — `message` human-readable,
	 * `error` a machine-readable kebab-case slug derived from the exception
	 * class name.
	 *
	 * @param Throwable $e The caught exception.
	 * @param string $context Optional short context label for the log line.
	 *
	 * @return JSONResponse The translated error response.
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md — Requirement: Exception-to-HTTP translation consumable
	 */
	protected function handleApiException(Throwable $e, string $context = ''): JSONResponse {
		$status = $this->exceptionStatus(e: $e);
		if ($status === null) {
			// Untyped/unexpected: generic 500, detailed server-side log only.
			return $this->errorResponse(e: $e, context: $context);
		}

		$this->logTranslatedException(e: $e, context: $context);

		return new JSONResponse(
			data: [
				'message' => $e->getMessage(),
				'error' => $this->errorSlug(e: $e),
			],
			statusCode: $status
		);
	}//end handleApiException()

	/**
	 * The ordered typed exception→HTTP-status map (tasks.md 1.2 / ADR-051), read once
	 * from exception-statuses.json beside this trait; the file says why each status.
	 *
	 * @var array<class-string, int>|null
	 */
	private static ?array $exceptionStatuses = null;

	/**
	 * Map a throwable to its HTTP status, or null for the generic-500 fallback.
	 *
	 * @param Throwable $e The caught exception.
	 *
	 * @return int|null The HTTP status, or null when untyped (→ generic 500).
	 */
	private function exceptionStatus(Throwable $e): ?int {
		foreach (self::exceptionStatuses() as $class => $status) {
			if ($e instanceof $class) {
				return $status;
			}
		}

		return null;
	}//end exceptionStatus()

	/**
	 * The typed exception→HTTP-status map, in match order.
	 *
	 * Matched via `instanceof` in file order, so subclasses translate the same as
	 * their parents; a subclass that needs a different status is listed first.
	 *
	 * @return array<class-string, int>
	 */
	private static function exceptionStatuses(): array {
		if (self::$exceptionStatuses === null) {
			$json = (string)file_get_contents(__DIR__ . '/exception-statuses.json');
			self::$exceptionStatuses = json_decode($json, true, 4, JSON_THROW_ON_ERROR)['statuses'];
		}

		return self::$exceptionStatuses;
	}//end exceptionStatuses()

	/**
	 * Derive the ADR-050 machine-readable kebab-case error slug from an
	 * exception class name (`RegisterNotFoundException` → `register-not-found`).
	 *
	 * @param Throwable $e The caught exception.
	 *
	 * @return string The kebab-case slug.
	 */
	private function errorSlug(Throwable $e): string {
		$basename = substr(strrchr('\\' . get_class($e), '\\'), 1);
		$trimmed = preg_replace(pattern: '/Exception$/', replacement: '', subject: $basename);
		$kebab = strtolower((string)preg_replace(pattern: '/([a-z0-9])([A-Z])/', replacement: '$1-$2', subject: (string)$trimmed));

		if ($kebab === '') {
			return 'error';
		}

		return $kebab;
	}//end errorSlug()

	/**
	 * Log a translated (typed, non-500) exception at warning level.
	 *
	 * @param Throwable $e The caught exception; its class maps to a status.
	 * @param string $context Optional short context label for the log line.
	 *
	 * @return void
	 */
	private function logTranslatedException(Throwable $e, string $context): void {
		$status = $this->exceptionStatus(e: $e);
		$this->exceptionLogger()?->warning(
			message: $this->exceptionLogLine(e: $e, context: $context) . ' (translated to HTTP ' . (string) $status . ')',
			context: [
				'exception' => $e,
				'status' => $status,
			]
		);
	}//end logTranslatedException()

	/**
	 * Log an exception and return a generic 500 JSON response.
	 *
	 * The real message/trace is written to the server log (when a logger is
	 * available on the consuming controller) and never exposed to the client.
	 *
	 * @param Throwable $e The caught exception.
	 * @param string $context Optional short context label for the log line.
	 *
	 * @return JSONResponse A generic internal-server-error response.
	 */
	protected function errorResponse(Throwable $e, string $context = ''): JSONResponse {
		$this->exceptionLogger()?->error(
			message: $this->exceptionLogLine(e: $e, context: $context),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'exception' => $e,
			]
		);

		return new JSONResponse(
			data: ['error' => 'Internal server error'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end errorResponse()

	/**
	 * The consuming controller's logger, or null when it exposes none.
	 *
	 * @return LoggerInterface|null The logger.
	 */
	private function exceptionLogger(): ?LoggerInterface {
		// Read through get_object_vars(): a consumer without a (set) logger
		// property simply has no 'logger' key.
		$logger = (get_object_vars($this)['logger'] ?? null);
		if ($logger instanceof LoggerInterface) {
			return $logger;
		}

		return null;
	}//end exceptionLogger()

	/**
	 * The log line of an exception: `[Class] context: message`, or `[Class] message` without a context label.
	 *
	 * @param Throwable $e The caught exception.
	 * @param string $context Optional short context label.
	 *
	 * @return string The log line.
	 */
	private function exceptionLogLine(Throwable $e, string $context): string {
		$contextPrefix = '';
		if ($context !== '') {
			$contextPrefix = $context . ': ';
		}

		return '[' . static::class . '] ' . $contextPrefix . $e->getMessage();
	}//end exceptionLogLine()
}//end trait
