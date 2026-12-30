<?php

/**
 * IdentifierMatchAudit: records a trusted match on a reveal-only identifier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\IdentifierMatch;

use OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\RevealFlusherInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes one reveal row per trusted match on a reveal-only identifier (a BSN).
 *
 * The seam never returns the number, but a match still tells the calling app
 * that a person with that number exists. Ruben decided (5 Dec 2026) that such
 * a match may run only when it is logged as a reveal: who asked, the calling
 * app, the schema, when, and whether it matched. The number itself is never
 * written. The row is flushed at once, because the request runs through the
 * calling app's controller, where OpenRegister's reveal middleware never runs.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
class IdentifierMatchAudit {

	/**
	 * Constructor.
	 *
	 * @param RevealCollector        $collector   The request's reveal collector.
	 * @param RevealFlusherInterface $flusher     Writes the collected reveals to the audit trail.
	 * @param IUserSession           $userSession Who asked.
	 * @param LoggerInterface        $logger      Logs a failed write.
	 */
	public function __construct(
		private readonly RevealCollector $collector,
		private readonly RevealFlusherInterface $flusher,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record one trusted match and write it now.
	 *
	 * @param IdentifierQuery      $query        The identifier kind and the calling app (the value is not written).
	 * @param array<string, mixed> $provider     The provider row (register and schema ids).
	 * @param string               $property     The matched property's name.
	 * @param list<string>         $matchedUuids The uuids of the matching rows.
	 *
	 * @return bool True when the row was written; false means the match must not be answered.
	 *
	 * @spec openspec/specs/semantic-schema-references/spec.md
	 */
	public function record(IdentifierQuery $query, array $provider, string $property, array $matchedUuids): bool {
		$this->collector->recordIdentifierMatch(
			match: new IdentifierMatchReveal(
				userId: ($this->userSession->getUser()?->getUID() ?? ''),
				callingApp: $query->callingApp,
				identifier: $query->identifier,
				property: $property,
				matchedUuids: $matchedUuids
			),
			schemaId: self::idOf(value: ($provider['schema'] ?? null)),
			registerId: self::idOf(value: ($provider['register'] ?? null))
		);

		return $this->flushed(provider: $provider);
	}//end record()

	/**
	 * Write the recorded match now, logging a failed write.
	 *
	 * @param array<string, mixed> $provider The provider row, for the schema slug in the log.
	 *
	 * @return bool True when the row was written; false means the match must not be answered.
	 */
	private function flushed(array $provider): bool {
		// The flusher reports a failed write as zero rows, never as an exception.
		try {
			$written = $this->flusher->flush();
		} catch (Throwable) {
			$written = 0;
		}

		if ($written > 0) {
			return true;
		}

		$this->logger->error(
			message: '[IdentifierMatchAudit] The match could not be logged; answering no match',
			context: ['schema' => ($provider['schemaSlug'] ?? null)]
		);
		return false;
	}//end flushed()

	/**
	 * A numeric register or schema id, or null.
	 *
	 * @param mixed $value The provider's id.
	 *
	 * @return int|null
	 */
	private static function idOf(mixed $value): ?int {
		if (is_numeric($value) === false) {
			return null;
		}

		return (int) $value;
	}//end idOf()
}//end class
