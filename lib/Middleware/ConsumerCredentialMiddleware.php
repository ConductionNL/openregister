<?php

/**
 * Authenticates an outside system by its consumer credential before the controller runs.
 *
 * An administrator sets up a Consumer (api/consumers) to give an outside
 * system its own credential, limited to what it may do. Until this class the
 * JWT and API-key checks in AuthorizationService had no caller, so the limit
 * an administrator configured was never applied (openregister#4042). This
 * middleware is that caller: on an API call that carries no Nextcloud user, it
 * reads the consumer credential from the request, lets AuthorizationService
 * check it (which binds the consumer's grant ceiling BEFORE acting as the
 * consumer's user), and refuses a bad credential with a uniform 401.
 *
 * What it does NOT do:
 *  - It never replaces a user Nextcloud already authenticated (session, app
 *    password, Basic): a request that has a user keeps it.
 *  - It only sees routes Nextcloud lets through without a login (`@PublicPage`
 *    API routes such as the objects API): Nextcloud's own security middleware
 *    runs before any app middleware and refuses a login-only route first.
 *  - A request without a consumer credential passes untouched, as before.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use Exception;
use OCA\OpenRegister\Exception\AuthenticationException;
use OCA\OpenRegister\Exception\TokenRateLimitExceededException;
use OCA\OpenRegister\Service\AuthorizationService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\Bruteforce\MaxDelayReached;
use Psr\Log\LoggerInterface;

/**
 * Runs the consumer JWT / API-key check on API calls that carry no user.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class ConsumerCredentialMiddleware extends Middleware {

	/**
	 * The header an outside system presents its consumer API key in.
	 *
	 * @var string
	 */
	public const API_KEY_HEADER = 'X-Api-Key';

	/**
	 * The brute-force action a refused consumer credential counts against.
	 *
	 * @var string
	 */
	public const THROTTLE_ACTION = 'openregister_consumer_credential';

	/**
	 * The path fragment that marks a request as part of the API surface.
	 *
	 * @var string
	 */
	private const API_PATH_MARKER = '/api/';

	/**
	 * The one body every refused credential gets, so a refusal never says
	 * whether the issuer, the signature, the key or the account was wrong.
	 *
	 * @var string
	 */
	private const REFUSAL = 'Unauthorized';

	/**
	 * Whether this request's credential was refused here.
	 *
	 * Only a refusal raised by this middleware is answered by it; the same
	 * exception type thrown by a controller stays that controller's business.
	 *
	 * @var boolean
	 */
	private bool $refusedHere = false;

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request       The incoming request.
	 * @param IUserSession         $userSession   Tells whether Nextcloud already authenticated a user.
	 * @param AuthorizationService $authorization Checks the credential and acts as the consumer's user.
	 * @param IThrottler           $throttler     Slows down a caller that keeps presenting bad credentials.
	 * @param LoggerInterface      $logger        Records a throttler that failed.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly IUserSession $userSession,
		private readonly AuthorizationService $authorization,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Authenticate the consumer credential an API call without a user carries.
	 *
	 * @param mixed  $controller The controller being dispatched.
	 * @param string $methodName The method being dispatched.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException When the credential is refused.
	 * @throws TokenRateLimitExceededException When the consumer's grant is over its limit.
	 * @throws MaxDelayReached When the caller's address presented too many bad credentials.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Fixed by the Middleware contract.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function beforeController($controller, $methodName): void {
		$this->refusedHere = false;
		if ($this->isApiRequest() === false || $this->userSession->getUser() !== null) {
			return;
		}

		$jwt    = $this->bearerJwt();
		$apiKey = trim((string) $this->request->getHeader(self::API_KEY_HEADER));
		if ($jwt === null && $apiKey === '') {
			return;
		}

		$this->refusedHere = true;
		$this->throttler->sleepDelayOrThrowOnMax(ip: $this->request->getRemoteAddress(), action: self::THROTTLE_ACTION);

		try {
			$this->authenticate(jwt: $jwt, apiKey: $apiKey);
		} catch (TokenRateLimitExceededException $overLimit) {
			// A good credential over its grant's limit is not a guess: not counted.
			throw $overLimit;
		} catch (AuthenticationException $refused) {
			$this->countRefusal();
			throw $refused;
		}

		$this->refusedHere = false;
	}//end beforeController()

	/**
	 * Answer this middleware's own refusals; rethrow everything else.
	 *
	 * @param mixed     $controller The controller that was dispatched.
	 * @param string    $methodName The method that was dispatched.
	 * @param Exception $exception  The exception thrown.
	 *
	 * @return Response 401 for a refused credential, 429 for a caller over a limit.
	 *
	 * @throws Exception Every exception this middleware did not raise.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Fixed by the Middleware contract.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function afterException($controller, $methodName, Exception $exception): Response {
		if ($this->refusedHere === false) {
			throw $exception;
		}

		$this->refusedHere = false;
		// Checked first: the rate-limit refusal is an AuthenticationException too.
		if ($exception instanceof TokenRateLimitExceededException) {
			$details  = $exception->getDetails();
			$response = new JSONResponse(
				data: ['error' => $exception->getMessage(), 'details' => $details],
				statusCode: $exception->getStatusCode()
			);
			$response->addHeader('Retry-After', (string) ($details['retryAfter'] ?? 60));
			return $response;
		}

		if ($exception instanceof AuthenticationException) {
			$response = new JSONResponse(data: ['error' => self::REFUSAL], statusCode: 401);
			$response->addHeader('WWW-Authenticate', 'Bearer');
			return $response;
		}

		if ($exception instanceof MaxDelayReached) {
			return new JSONResponse(data: ['error' => 'Too many requests'], statusCode: 429);
		}

		throw $exception;
	}//end afterException()

	/**
	 * Check the JWT when the call carries one, else the API key.
	 *
	 * @param string|null $jwt    The Bearer JWT header value, or null.
	 * @param string      $apiKey The X-Api-Key value.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException When the credential is refused.
	 */
	private function authenticate(?string $jwt, string $apiKey): void {
		if ($jwt !== null) {
			$this->authorization->authorizeJwt(authorization: $jwt);
			return;
		}

		$this->authorization->authorizeApiKey(header: $apiKey, keys: []);
	}//end authenticate()

	/**
	 * The Authorization header when it carries a Bearer JWT (three dot-separated parts), else null.
	 *
	 * A Bearer value that is not shaped like a JWT is a Nextcloud app token or
	 * an OAuth token: Nextcloud's own login handles those, so it is left alone.
	 *
	 * @return string|null The whole header value ("Bearer <jwt>").
	 */
	private function bearerJwt(): ?string {
		$header = trim((string) $this->request->getHeader('Authorization'));
		if (strncasecmp($header, 'Bearer ', 7) !== 0) {
			return null;
		}

		$token = trim(substr($header, 7));
		if (preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*$/', $token) !== 1) {
			return null;
		}

		return 'Bearer '.$token;
	}//end bearerJwt()

	/**
	 * Count one refused credential against the caller's address; a failing throttler only logs.
	 *
	 * @return void
	 */
	private function countRefusal(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: $this->request->getRemoteAddress());
		} catch (\Throwable $failure) {
			$this->logger->warning('[ConsumerCredentialMiddleware] registerAttempt failed: '.$failure->getMessage());
		}
	}//end countRefusal()

	/**
	 * Whether the request is an API call.
	 *
	 * @return bool
	 */
	private function isApiRequest(): bool {
		$path = $this->request->getPathInfo();
		if (is_string($path) === false || $path === '') {
			return false;
		}

		return str_contains($path, self::API_PATH_MARKER);
	}//end isApiRequest()
}//end class
