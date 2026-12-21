<?php
/**
 * Evaluates one consent-shaped property with the acting identity, address and user agent of the write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEnvelopeEvaluatorInterface;
use OCA\OpenRegister\Service\Consent\ConsentEvidenceSource;
use OCA\OpenRegister\Service\Consent\ConsentPropertyWrite;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Resolves the Nextcloud-coupled inputs (acting identity, IP, user agent) and delegates the pure
 * append-only check and evidence fill to {@see ConsentEnvelopeEvaluatorInterface}.
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
class ConsentPropertyEvaluation {

	/**
	 * Constructor.
	 *
	 * @param ConsentEnvelopeEvaluatorInterface $evaluator   Pure property-level evaluator (append-only check + evidence fill), Core's port.
	 * @param IUserSession                      $userSession Current user session (acting identity).
	 * @param IRequest                          $request     Current request (IP + user agent).
	 */
	public function __construct(
		private readonly ConsentEnvelopeEvaluatorInterface $evaluator,
		private readonly IUserSession $userSession,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Evaluate the property a save is on.
	 *
	 * @param ConsentApplyRun $run The save, the property being evaluated and the incoming payload so far
	 *                             (for the value and `subjectProperty` resolution).
	 *
	 * @return array{refused: bool, value: array<int, array<string, mixed>>, message: string|null} The evaluator's answer.
	 *
	 * @spec openspec/specs/consent-evidence-envelope/spec.md#requirement-the-system-must-fill-evidentiary-fields-on-a-new-consent-entry
	 */
	public function evaluate(ConsentApplyRun $run): array {
		$context = $run->context;
		$name    = $run->property;
		$data    = $run->data;
		return $this->evaluator->evaluate(
			write: new ConsentPropertyWrite(
				name: $name,
				annotation: $context->properties[$name],
				incoming: ($data[$name] ?? []),
				persisted: ($context->persisted[$name] ?? [])
			),
			source: new ConsentEvidenceSource(
				actingIdentity: $this->resolveActingIdentity(annotation: $context->properties[$name], allData: $data),
				ipAddress: $this->safeRemoteAddress(),
				userAgent: $this->safeUserAgent()
			)
		);
	}//end evaluate()

	/**
	 * Resolve the identity to record as "by" on a newly appended entry: the
	 * acting Nextcloud user, or — when the caller writes on a data subject's
	 * behalf and no user is active — the declared `subjectProperty`'s value.
	 *
	 * @param array<string, mixed> $annotation The property's `x-openregister-consent` declaration.
	 * @param array<string, mixed> $allData The full incoming object payload.
	 *
	 * @return string|null
	 */
	private function resolveActingIdentity(array $annotation, array $allData): ?string {
		$actor = $this->userSession->getUser();
		if ($actor !== null) {
			return $actor->getUID();
		}

		$subjectProperty = ($annotation['subjectProperty'] ?? null);
		if (is_string($subjectProperty) === false) {
			return null;
		}

		$resolved = ($allData[$subjectProperty] ?? null);
		if (is_string($resolved) === true) {
			return $resolved;
		}

		return null;
	}//end resolveActingIdentity()

	/**
	 * The caller's remote address, or null when unavailable (e.g. a CLI/occ write).
	 *
	 * @return string|null
	 */
	private function safeRemoteAddress(): ?string {
		try {
			$address = $this->request->getRemoteAddress();
			if ($address === '') {
				return null;
			}

			return $address;
		} catch (Throwable $failure) {
			return null;
		}
	}//end safeRemoteAddress()

	/**
	 * The caller's User-Agent header, or null when unavailable.
	 *
	 * @return string|null
	 */
	private function safeUserAgent(): ?string {
		try {
			$agent = $this->request->getHeader('User-Agent');
			if ($agent === '') {
				return null;
			}

			return $agent;
		} catch (Throwable $failure) {
			return null;
		}
	}//end safeUserAgent()
}//end class
