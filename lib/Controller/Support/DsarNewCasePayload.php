<?php

/**
 * OpenRegister dsar case domain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCA\OpenRegister\Service\Gdpr\DataSubjectDeadline;

/**
 * The payload a new data-subject-request case is saved with.
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */
final class DsarNewCasePayload {
	/**
	 * Constructor.
	 *
	 * @param DateInputParserInterface $dates Parses the request's received date.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function __construct(
		private readonly DateInputParserInterface $dates,
	) {
	}//end __construct()

	/**
	 * The request parameters as a case payload: without identity, with its legal deadline.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The case payload.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function fromRequest(array $params): array {
		return $this->withLegalDeadline(body: $this->withoutIdentity(body: $params));
	}//end fromRequest()

	/**
	 * The case payload without framework-injected keys and without the caller's identity.
	 *
	 * `saveObject()` resolves its target from the payload (`@self.id` first,
	 * then `id`) and the write is PUT-semantic, so a create carrying either
	 * would overwrite an existing case and null every field it omitted. This
	 * endpoint creates.
	 *
	 * @param array<string, mixed> $body The request parameters.
	 *
	 * @return array<string, mixed> The case payload.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	private function withoutIdentity(array $body): array {
		$self = (array)($body['@self'] ?? []);
		unset($self['id'], $self['uuid']);
		unset($body['_route'], $body['id'], $body['uuid'], $body['@self']);
		if ($self !== []) {
			$body['@self'] = $self;
		}

		return $body;
	}//end withoutIdentity()

	/**
	 * Stamp the art-12(3) base deadline on a new case that carries none.
	 *
	 * A case created with a `receivedAt` and no `dueAt` gets `dueAt` =
	 * receivedAt + one month (DataSubjectDeadline). Without it the case's
	 * days-remaining, overdue flag and escalation tier have nothing to count
	 * from, so the Cases tab showed no deadline and never flagged a case
	 * overdue. A `dueAt` the caller sent is kept; an unparseable `receivedAt`
	 * is left for the schema validation to refuse.
	 *
	 * @param array<string, mixed> $body The case payload.
	 *
	 * @return array<string, mixed> The payload, with `dueAt` when derivable.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-new-data-subject-request-starts-in-the-received-state
	 */
	private function withLegalDeadline(array $body): array {
		$receivedAt = $body['receivedAt'] ?? null;
		if (empty($body['dueAt']) === false || is_string($receivedAt) === false || $receivedAt === '') {
			return $body;
		}

		$received = $this->dates->normalize(value: $receivedAt);
		if ($received === null) {
			return $body;
		}

		$body['dueAt'] = (new DataSubjectDeadline())->computeDueAt(receivedAt: $received)->format(DATE_ATOM);
		return $body;
	}//end withLegalDeadline()
}//end class
