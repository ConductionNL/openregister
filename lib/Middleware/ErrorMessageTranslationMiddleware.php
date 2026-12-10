<?php

/**
 * Translates the message of an OpenRegister client-error response into the
 * caller's language.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IL10N;
use Throwable;

/**
 * Services and listeners refuse a request with an English exception message
 * that a controller hands to the caller as `message` or `error` (openregister#1904).
 * This middleware passes those members of a 4xx JSON response through the
 * app's backend catalogue (`l10n/<lang>.json`), so a Dutch caller reads Dutch.
 *
 * A message the catalogue does not hold stays as it is, so an untranslated
 * refusal reads exactly as before. A message with a `%` is left alone: it was
 * built with sprintf and is no catalogue key, and handing it to t() would run
 * it through vsprintf. Registered right after the problem-details renderer, so
 * (afterController running in reverse order) it acts just before that renderer
 * copies the message into `detail`.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */
class ErrorMessageTranslationMiddleware extends Middleware {

	/**
	 * The response members that carry a sentence for the caller.
	 *
	 * @var list<string>
	 */
	private const MESSAGE_MEMBERS = ['message', 'error', 'detail'];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The app's translator for the current request.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Translate the message members of a client-error JSON response.
	 *
	 * @param mixed    $controller The controller that ran.
	 * @param string   $methodName The method that ran.
	 * @param Response $response   The response.
	 *
	 * @return Response The same response, its messages translated where the catalogue knows them.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The Middleware contract fixes this signature.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	public function afterController($controller, $methodName, Response $response): Response {
		$status = $response->getStatus();
		if ($response instanceof JSONResponse === false || $status < 400 || $status >= 500) {
			return $response;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return $response;
		}

		$changed = false;
		foreach (self::MESSAGE_MEMBERS as $member) {
			$value = ($data[$member] ?? null);
			if (is_string($value) === false) {
				continue;
			}

			$translated = $this->translated(message: $value);
			if ($translated !== $value) {
				$data[$member] = $translated;
				$changed       = true;
			}
		}

		if ($changed === true) {
			$response->setData($data);
		}

		return $response;
	}//end afterController()

	/**
	 * One message in the caller's language, or the message itself when it is no catalogue key.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string
	 */
	private function translated(string $message): string {
		if ($message === '' || str_contains($message, '%') === true) {
			return $message;
		}

		try {
			return (string)$this->l10n->t($message);
		} catch (Throwable) {
			// A translator failure never turns a refusal into a server error.
			return $message;
		}
	}//end translated()
}//end class
