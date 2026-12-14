<?php

/**
 * What a grant must be before it may be issued (task 1.1, C40.1).
 *
 * Every refusal here exists because the alternative is a token that is wider
 * than it looks:
 *
 * 🔴 NO VERBS AT ALL. An empty list is the shape that turns a filter into an
 * unconditional grant when somebody later writes the intersection as "if the
 * list is empty, do not narrow". Refused at issue, and `TokenGrant::permits()`
 * answers false for it anyway, so the trap is closed twice.
 *
 * 🔴 `manage`. It changes the access rules themselves, so a token holding it
 * can widen its own audience (D-3).
 *
 * 🔴 A VERB THE ISSUER DOES NOT HOLD. A grant is a filter over the issuer's
 * rights, so minting one wider than their own is not narrowing, it is
 * escalation with extra steps.
 *
 * 🔴 NO END DATE. An optional expiry is an expiry nobody sets, and the
 * six-week migration token kept for six years is the finding that follows
 * (C-access-and-privacy-43, a `must` and a matrix hole).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeInterface;

/**
 * Refuses a grant that cannot be issued, naming why.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class TokenGrantValidator {

	/**
	 * How many days ahead a lapsing grant is warned about.
	 *
	 * @var int
	 */
	public const LAPSE_WARNING_DAYS = 14;

	/**
	 * Constructor.
	 *
	 * @param PermissionCatalogueInterface $catalogue The canonical verb vocabulary.
	 */
	public function __construct(
		private readonly PermissionCatalogueInterface $catalogue,
	) {
	}//end __construct()

	/**
	 * Why a grant may not be issued, or null when it may.
	 *
	 * @param TokenGrantIssue $issue The submitted grant, the issuer's own verbs and the moment of issue.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function refusalFor(TokenGrantIssue $issue): ?string {
		$grant = $issue->grant;
		// The four checks run in the ORDER they used to, and each returns the
		// same sentence it used to, because the first refusal is the one the
		// caller shows and reordering them would change which one that is.
		return ($this->verbRefusal(verbs: ($grant['verbs'] ?? null), issuerVerbs: $issue->issuerVerbs)
			?? $this->expiryRefusal(grant: $grant, now: $issue->now)
			?? $this->axisRefusal(grant: $grant)
			?? $this->rateLimitRefusal(rateLimit: ($grant['rateLimit'] ?? null)));
	}//end refusalFor()

	/**
	 * Why the grant's verb list may not be issued, or null when it may.
	 *
	 * @param mixed              $verbs       The submitted verb list, unchecked.
	 * @param array<int, string> $issuerVerbs The verbs the issuer themselves holds.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function verbRefusal(mixed $verbs, array $issuerVerbs): ?string {
		if (is_array($verbs) === false || $verbs === []) {
			return 'a grant must name at least one verb; an empty list is not "every verb", it is a filter that filters nothing';
		}

		return $this->listedVerbRefusal(verbs: $verbs, issuerVerbs: $issuerVerbs);
	}//end verbRefusal()

	/**
	 * Why a non-empty verb list may not be issued: the first verb that may not be granted, or null.
	 *
	 * @param array<mixed>       $verbs       The submitted verbs.
	 * @param array<int, string> $issuerVerbs The verbs the issuer themselves holds.
	 *
	 * @return string|null The reason, or null.
	 */
	private function listedVerbRefusal(array $verbs, array $issuerVerbs): ?string {
		// Each list a verb must be on, with the sentence that names its absence,
		// in the order the checks have always run.
		$required = [
			'"%s" is not a permission verb this instance knows'                        => $this->catalogue->verbs(),
			'"%s" is wider than the issuer\'s own rights; a token narrows, it never mints' => $issuerVerbs,
		];
		foreach ($verbs as $verb) {
			$refusal = self::singleVerbRefusal(verb: (string)$verb, required: $required);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end listedVerbRefusal()

	/**
	 * Why one verb may not be granted, or null when it may.
	 *
	 * @param string                            $verb     The verb.
	 * @param array<string, array<int, string>> $required Refusal sentence (with `%s` for the verb) => the list the verb must be on.
	 *
	 * @return string|null The reason, or null.
	 */
	private static function singleVerbRefusal(string $verb, array $required): ?string {
		if ($verb === TokenGrant::UNGRANTABLE) {
			return sprintf('"%s" cannot be granted to a token: it changes the access rules themselves', $verb);
		}

		foreach ($required as $sentence => $list) {
			if (in_array($verb, $list, true) === false) {
				return sprintf($sentence, $verb);
			}
		}

		return null;
	}//end singleVerbRefusal()

	/**
	 * Why the grant's end date may not be issued, or null when it may.
	 *
	 * @param array<string, mixed> $grant The submitted grant.
	 * @param DateTimeInterface    $now   The moment of issue.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function expiryRefusal(array $grant, DateTimeInterface $now): ?string {
		$expiresAt = ($grant['expiresAt'] ?? null);
		if (is_string($expiresAt) === false || $expiresAt === '') {
			return 'a grant must carry an end date; a token without one is not issued';
		}

		return self::parsedExpiryRefusal(grant: $grant, now: $now);
	}//end expiryRefusal()

	/**
	 * Why a present end date may not be issued: unreadable, or already past.
	 *
	 * @param array<string, mixed> $grant The submitted grant, its `expiresAt` a non-empty string.
	 * @param DateTimeInterface    $now   The moment of issue.
	 *
	 * @return string|null The reason, or null.
	 */
	private static function parsedExpiryRefusal(array $grant, DateTimeInterface $now): ?string {
		$parsed = TokenGrant::fromStored(stored: $grant);
		if ($parsed === null || $parsed->expiresAt === null) {
			return sprintf('the end date "%s" could not be read as a date', $grant['expiresAt']);
		}

		if ($parsed->isExpired(now: $now) === true) {
			return 'the end date is in the past, so the token would be issued already lapsed';
		}

		return null;
	}//end parsedExpiryRefusal()

	/**
	 * Why the grant's register and schema axes may not be issued.
	 *
	 * @param array<string, mixed> $grant The submitted grant.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function axisRefusal(array $grant): ?string {
		foreach (['registers', 'schemas'] as $axis) {
			if (array_key_exists($axis, $grant) === false) {
				continue;
			}

			$refusal = self::singleAxisRefusal(axis: $axis, value: $grant[$axis]);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end axisRefusal()

	/**
	 * Why one present axis may not be issued, or null when it may.
	 *
	 * @param string $axis  `registers` or `schemas`.
	 * @param mixed  $value The submitted value of that axis.
	 *
	 * @return string|null The reason, or null.
	 */
	private static function singleAxisRefusal(string $axis, mixed $value): ?string {
		if (is_array($value) === false) {
			return sprintf('"%s" must be a list of slugs when it is present at all', $axis);
		}

		// A present-but-empty axis is refused rather than silently read as
		// "every one": the two readings are opposite, and the empty list is
		// the one a form produces when nobody chose anything.
		if ($value === []) {
			return sprintf(
				'"%s" is present but empty; leave it out to mean "not scoped by %s", because an empty list reads as both "none" and "all"',
				$axis,
				$axis
			);
		}

		return null;
	}//end singleAxisRefusal()

	/**
	 * Why the grant's rate limit may not be issued, or null when it may.
	 *
	 * @param mixed $rateLimit The submitted rate limit, unchecked.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function rateLimitRefusal(mixed $rateLimit): ?string {
		if ($rateLimit !== null && (is_numeric($rateLimit) === false || (int)$rateLimit < 1)) {
			return 'a rate limit must be a positive number of calls per minute';
		}

		return null;
	}//end rateLimitRefusal()

	/**
	 * Whether a grant lapses soon enough to warn its holder about (C40.2).
	 *
	 * @param TokenGrant        $grant The grant.
	 * @param DateTimeInterface $now   The moment.
	 *
	 * @return bool True when it lapses within {@see self::LAPSE_WARNING_DAYS} days.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function lapsesSoon(TokenGrant $grant, DateTimeInterface $now): bool {
		return self::lapsesWithin(daysLeft: $grant->daysLeft(now: $now), within: self::LAPSE_WARNING_DAYS);
	}//end lapsesSoon()

	/**
	 * Whether a grant with this many days left lapses within the window.
	 *
	 * @param int|null $daysLeft The grant's days left, null when it has no end date.
	 * @param int      $within   How many days ahead counts as soon.
	 *
	 * @return bool True when the holder should be warned.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function lapsesWithin(?int $daysLeft, int $within): bool {
		if ($daysLeft === null) {
			return false;
		}

		return ($daysLeft >= 0 && $daysLeft <= $within);
	}//end lapsesWithin()
}//end class
