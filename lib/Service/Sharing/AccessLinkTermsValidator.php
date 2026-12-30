<?php

/**
 * Validates the terms an access link is minted with.
 *
 * Pure checks on the request: the subject kind and id, the declared capabilities,
 * the journey an edit link carries and the expiry. Each refusal names what is
 * wrong, and none of them touches the store or draws a secret, so the service
 * answers every one of them before anything is written.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use DateTime;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AccessLink;

/**
 * The refusals of an access link mint, away from the lifecycle.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
class AccessLinkTermsValidator {

	/**
	 * The subject kind, normalised.
	 *
	 * @param string $subjectType The requested kind.
	 *
	 * @return string `object`, `view`, `file` or `object-draft`.
	 *
	 * @throws InvalidArgumentException When the kind is not one a link can open.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function requireSubjectType(string $subjectType): string {
		$subjectType = strtolower(trim($subjectType));
		if ($subjectType === AccessLink::SUBJECT_OBJECT_DRAFT) {
			return $subjectType;
		}

		if (in_array($subjectType, AccessLink::SUBJECT_TYPES, true) === false) {
			throw $this->unknownSubject(subjectType: $subjectType);
		}

		return $subjectType;
	}//end requireSubjectType()

	/**
	 * The refusal of a kind a link cannot open, naming the kinds it can.
	 *
	 * @param string $subjectType The requested kind.
	 *
	 * @return InvalidArgumentException The refusal.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function unknownSubject(string $subjectType): InvalidArgumentException {
		return new InvalidArgumentException(
			sprintf(
				"'%s' is not a link subject: use %s.",
				$subjectType,
				implode(', ', AccessLink::SUBJECT_TYPES)
			)
		);
	}//end unknownSubject()

	/**
	 * The subject identifier, trimmed.
	 *
	 * @param string $subjectId The requested subject.
	 *
	 * @return string The trimmed subject.
	 *
	 * @throws InvalidArgumentException When no subject is named.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function requireSubjectId(string $subjectId): string {
		$subjectId = trim($subjectId);
		if ($subjectId === '') {
			throw new InvalidArgumentException('An access link must name the subject it opens.');
		}

		return $subjectId;
	}//end requireSubjectId()

	/**
	 * The capability set a link is minted with.
	 *
	 * Empty means read. Read is always present, because comment and upload are
	 * things done to something the holder can see, and a comment-only link that
	 * serves nothing is a link with no use. A capability this app does not know
	 * is refused rather than dropped: silently dropping one would mint a link
	 * narrower than the caller asked for and tell nobody.
	 *
	 * @param array<int, string> $capabilities The requested capabilities.
	 *
	 * @return array<int, string> The declared set, read first.
	 *
	 * @throws InvalidArgumentException When a capability is not one this app knows.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function normaliseCapabilities(array $capabilities): array {
		$declared = [AccessLink::CAP_READ];

		foreach ($capabilities as $candidate) {
			$name = $this->capabilityName(candidate: $candidate);
			if ($name !== '' && in_array($name, $declared, true) === false) {
				$declared[] = $name;
			}
		}

		return $declared;
	}//end normaliseCapabilities()

	/**
	 * One requested capability, lower-cased and trimmed; '' for a blank one.
	 *
	 * @param mixed $candidate The requested capability.
	 *
	 * @return string The capability name, or ''.
	 *
	 * @throws InvalidArgumentException When it is not a string, or not a capability this app knows.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function capabilityName(mixed $candidate): string {
		if (is_string($candidate) === false) {
			throw new InvalidArgumentException('A capability must be named as a string.');
		}

		$name = strtolower(trim($candidate));
		if ($name === '') {
			return '';
		}

		$this->assertKnownCapability(name: $name);

		return $name;
	}//end capabilityName()

	/**
	 * Refuse a capability this app does not know.
	 *
	 * @param string $name The lower-cased capability name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not one of AccessLink::CAPABILITIES.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function assertKnownCapability(string $name): void {
		if (in_array($name, AccessLink::CAPABILITIES, true) === false) {
			throw new InvalidArgumentException(
				sprintf(
					"'%s' is not a link capability: use %s.",
					$name,
					implode(', ', AccessLink::CAPABILITIES)
				)
			);
		}
	}//end assertKnownCapability()

	/**
	 * Refuse a draft preview link that would do more than read.
	 *
	 * @param string             $subjectType The validated subject kind.
	 * @param array<int, string> $capabilities The declared capabilities.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a draft preview link asks for more than read.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public function requireReadOnlyPreview(string $subjectType, array $capabilities): void {
		if ($subjectType === AccessLink::SUBJECT_OBJECT_DRAFT && $capabilities !== [AccessLink::CAP_READ]) {
			throw new InvalidArgumentException('A draft preview link can only read.');
		}
	}//end requireReadOnlyPreview()

	/**
	 * The journey of a link that declares edit: it must be over one object and name its journey.
	 *
	 * @param string      $subjectType The validated subject kind.
	 * @param string|null $journey     The trimmed journey, or null.
	 *
	 * @return string The journey's uuid.
	 *
	 * @throws InvalidArgumentException When the link is not over one object, or names no journey.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function requireObjectJourney(string $subjectType, ?string $journey): string {
		if ($subjectType !== AccessLink::SUBJECT_OBJECT) {
			throw new InvalidArgumentException('Only a link over one object can declare edit.');
		}

		if ($journey === null) {
			throw new InvalidArgumentException('A link that declares edit must name the journey it changes the object through.');
		}

		return $journey;
	}//end requireObjectJourney()

	/**
	 * The end date a link must carry.
	 *
	 * @param string|null $expiresAt The requested end date.
	 *
	 * @return DateTime The parsed end date.
	 *
	 * @throws InvalidArgumentException When it is absent, unreadable or already past.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function requireExpiry(?string $expiresAt): DateTime {
		$raw = trim((string)$expiresAt);
		if ($raw === '') {
			throw new InvalidArgumentException(
				'An access link must carry an expiry: pass expiresAt as a date this instance can read.'
			);
		}

		$expiry = $this->readableDate(raw: $raw);
		if ($expiry <= new DateTime()) {
			throw new InvalidArgumentException('An access link must expire in the future.');
		}

		return $expiry;
	}//end requireExpiry()

	/**
	 * A requested end date, read.
	 *
	 * @param string $raw The trimmed, non-empty end date.
	 *
	 * @return DateTime The date.
	 *
	 * @throws InvalidArgumentException When this instance cannot read it.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function readableDate(string $raw): DateTime {
		try {
			return new DateTime($raw);
		} catch (Exception $unreadable) {
			unset($unreadable);
			throw new InvalidArgumentException(
				sprintf("'%s' is not a date this instance can read: pass expiresAt as an ISO 8601 date.", $raw)
			);
		}
	}//end readableDate()

}//end class
