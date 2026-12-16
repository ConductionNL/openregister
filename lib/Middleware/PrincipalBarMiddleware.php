<?php

/**
 * Refuses every write by a barred account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCA\OpenRegister\Kernel\Contracts\PrincipalBarReaderInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Middleware;

/**
 * A barred account keeps reading and stops writing (D-6).
 *
 * Every request that is not GET, HEAD or OPTIONS from a signed-in account
 * with a bar in force is refused with 403 and the bar's reason, before any
 * controller runs. Nothing the account wrote earlier is touched. An instance
 * that bars nobody answers as before.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
class PrincipalBarMiddleware extends Middleware {

	/**
	 * Methods that only read.
	 */
	private const READS = ['GET', 'HEAD', 'OPTIONS'];

	/**
	 * Constructor.
	 *
	 * @param InboundCall                 $call The request and the session.
	 * @param PrincipalBarReaderInterface $bars The bars in force.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly InboundCall $call,
		private readonly PrincipalBarReaderInterface $bars,
	) {
	}//end __construct()

	/**
	 * Refuse a write by a barred account.
	 *
	 * @param Controller|string $controller The controller about to run.
	 * @param string            $methodName The method about to run.
	 *
	 * @return void
	 *
	 * @throws PrincipalBarredException When the account is barred and the request writes.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by OCP Middleware::beforeController().
	 */
	#[\Override]
	public function beforeController(Controller|string $controller, string $methodName): void {
		if (in_array(strtoupper((string) $this->call->request->getMethod()), self::READS, true) === true) {
			return;
		}

		$user = $this->call->userSession->getUser();
		if ($user === null) {
			return;
		}

		$bar = $this->bars->barOf(userId: $user->getUID());
		if ($bar !== null) {
			throw new PrincipalBarredException(reason: $bar['reason']);
		}
	}//end beforeController()

	/**
	 * Answer a bar with 403 and its reason; any other exception is not ours.
	 *
	 * @param Controller|string $controller The controller that was to run.
	 * @param string            $methodName The method that was to run.
	 * @param \Exception        $exception  The exception thrown.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @throws \Exception The exception itself, when it is not a bar.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by OCP Middleware::afterException().
	 */
	#[\Override]
	public function afterException(Controller|string $controller, string $methodName, \Exception $exception): JSONResponse {
		if (($exception instanceof PrincipalBarredException) === false) {
			throw $exception;
		}

		return new JSONResponse(
			['error' => $exception->getMessage(), 'reason' => 'principal_barred', 'barReason' => $exception->reason],
			Http::STATUS_FORBIDDEN
		);
	}//end afterException()
}//end class
