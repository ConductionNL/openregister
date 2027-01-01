<?php
/**
 * Where a consent write comes from: the acting identity, the remote address and the user agent.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEvidenceSource;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Resolves the Nextcloud-coupled evidence of a consent write.
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
class ConsentWriteOrigin {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Current user session (acting identity).
	 * @param IRequest     $request     Current request (IP + user agent).
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The evidence source of a newly appended entry.
	 *
	 * @param array<string, mixed> $annotation The property's `x-openregister-consent` declaration.
	 * @param array<string, mixed> $allData    The full incoming object payload.
	 *
	 * @return ConsentEvidenceSource
	 *
	 * @spec openspec/specs/consent-evidence-envelope/spec.md#requirement-the-system-must-fill-evidentiary-fields-on-a-new-consent-entry
	 */
	public function source(array $annotation, array $allData): ConsentEvidenceSource {
		return new ConsentEvidenceSource(
			actingIdentity: $this->resolveActingIdentity(annotation: $annotation, allData: $allData),
			ipAddress: $this->safeRemoteAddress(),
			userAgent: $this->safeUserAgent()
		);
	}//end source()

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
