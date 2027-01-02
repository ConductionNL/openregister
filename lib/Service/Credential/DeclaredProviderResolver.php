<?php

/**
 * DeclaredProviderResolver — decides whether an app-declared provider is admitted.
 *
 * Admission states:
 *   - `admitted` — a valid `extends` declaration that is provably narrower than its
 *     reviewed base (no approval needed), or a valid declaration whose current
 *     digest carries an administrator approval as its latest decision;
 *   - `pending`  — a valid declaration with no decision on its current digest
 *     (never decided, or edited since the decision);
 *   - `rejected` / `revoked` — the latest decision on the current digest;
 *   - `invalid`  — the declaring file failed validation;
 *   - `unknown`  — no enabled app declares the identifier (disabled, uninstalled).
 *
 * Only an admitted declaration yields a provider entry, and that entry has the same
 * shape the reviewed catalogue serves, so the broker guards it with exactly the same
 * four guards. The entry is always a proxy entry: `inject_only` is forced false.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * Layers the admission decision over the discovered declarations.
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-novel-declaration-is-unusable-until-an-administrator-approves-it
 */
class DeclaredProviderResolver {

	/**
	 * Usable: narrowing, or approved on the current digest.
	 *
	 * @var string
	 */
	public const STATUS_ADMITTED = DeclaredProviderStatus::ADMITTED;

	/**
	 * Waiting for an administrator decision on the current digest.
	 *
	 * @var string
	 */
	public const STATUS_PENDING = DeclaredProviderStatus::PENDING;

	/**
	 * Rejected by an administrator on the current digest.
	 *
	 * @var string
	 */
	public const STATUS_REJECTED = DeclaredProviderStatus::REJECTED;

	/**
	 * Revoked by an administrator on the current digest.
	 *
	 * @var string
	 */
	public const STATUS_REVOKED = DeclaredProviderStatus::REVOKED;

	/**
	 * The declaring file failed validation.
	 *
	 * @var string
	 */
	public const STATUS_INVALID = DeclaredProviderStatus::INVALID;

	/**
	 * No enabled app declares the identifier.
	 *
	 * @var string
	 */
	public const STATUS_UNKNOWN = DeclaredProviderStatus::UNKNOWN;

	/**
	 * Decision statuses an approval record may carry, mapped to the admission state they give.
	 *
	 * @var array<string, string>
	 */
	private const DECISIONS = [
		'approved' => self::STATUS_ADMITTED,
		'rejected' => self::STATUS_REJECTED,
		'revoked'  => self::STATUS_REVOKED,
		'pending'  => self::STATUS_PENDING,
	];

	/**
	 * Constructor.
	 *
	 * @param DeclaredProviderLoader    $loader    The discovered declarations.
	 * @param DeclaredProviderApprovals $approvals The administrator decisions.
	 * @param DeclarationValidator      $validator Computes the current digest.
	 */
	public function __construct(
		private readonly DeclaredProviderLoader $loader,
		private readonly DeclaredProviderApprovals $approvals,
		private readonly DeclarationValidator $validator,
	) {
	}//end __construct()

	/**
	 * Whether an identifier is in the declared (namespaced) identifier space.
	 *
	 * Reviewed catalogue identifiers never carry a colon, so a declaration can never
	 * shadow one.
	 *
	 * @param string $identifier The provider identifier.
	 *
	 * @return bool True for `<appId>:<localId>`.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-declared-identifiers-are-namespaced-and-cannot-shadow-the-reviewed-catalogue
	 */
	public function isDeclaredIdentifier(string $identifier): bool {
		return str_contains($identifier, ':');
	}//end isDeclaredIdentifier()

	/**
	 * The admission state of a declared identifier.
	 *
	 * @param string $identifier The `<appId>:<localId>` identifier.
	 *
	 * @return array{status: string, origin: string, lane: string, entry: array<string, mixed>|null}
	 *         `entry` is set only when the status is `admitted`.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-novel-declaration-is-unusable-until-an-administrator-approves-it
	 */
	public function resolve(string $identifier): array {
		$declaration = $this->declarationOf(identifier: $identifier);
		if ($declaration === null) {
			return ['status' => self::STATUS_UNKNOWN, 'origin' => '', 'lane' => '', 'entry' => null];
		}

		$origin = $declaration['app'];
		if ($declaration['valid'] === false) {
			return ['status' => self::STATUS_INVALID, 'origin' => $origin, 'lane' => '', 'entry' => null];
		}

		return $this->laneState(identifier: $identifier, declaration: $declaration);
	}//end resolve()

	/**
	 * The state of a valid declaration in its lane; only an admitted one carries its provider entry.
	 *
	 * @param string               $identifier  The identifier.
	 * @param array<string, mixed> $declaration The valid declaration.
	 *
	 * @return array{status: string, origin: string, lane: string, entry: array<string, mixed>|null} The state.
	 */
	private function laneState(string $identifier, array $declaration): array {
		$origin = $declaration['app'];
		$status = $this->laneStatus(identifier: $identifier, declaration: $declaration);
		$entry  = null;
		if ($status === self::STATUS_ADMITTED) {
			$entry = $this->providerEntry(declared: $declaration['entry'], origin: $origin);
		}

		return ['status' => $status, 'origin' => $origin, 'lane' => $declaration['lane'], 'entry' => $entry];
	}//end laneState()

	/**
	 * The discovered declaration of an identifier, or null outside the declared space or when none.
	 *
	 * DeclaredProviderDecisions reads the declaration it decides on here, so it
	 * sees exactly the declaration this resolver admits.
	 *
	 * @param string $identifier The provider identifier.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-approval-decisions-are-recorded-in-the-audit-trail-with-the-deciding-user
	 */
	public function declarationOf(string $identifier): ?array {
		if ($this->isDeclaredIdentifier(identifier: $identifier) === false) {
			return null;
		}

		return $this->loader->get(identifier: $identifier);
	}//end declarationOf()

	/**
	 * The admission state of a valid declaration: a narrowing lane is admitted outright,
	 * any other lane takes the latest decision on its current digest.
	 *
	 * @param string               $identifier  The identifier.
	 * @param array<string, mixed> $declaration The valid declaration.
	 *
	 * @return string The status.
	 */
	private function laneStatus(string $identifier, array $declaration): string {
		if ($declaration['lane'] === DeclarationValidator::LANE_NARROWING) {
			return self::STATUS_ADMITTED;
		}

		return $this->decidedStatus(
			identifier: $identifier,
			digest: $this->validator->digest(entry: $declaration['entry'])
		);
	}//end laneStatus()

	/**
	 * Every discovered valid declaration as a provider picker may see it: never its rules or host.
	 *
	 * An invalid declaration admits nothing and is not offered; the administrator review
	 * view reads the declarations itself and shows the reason.
	 *
	 * @return array<int, array{identifier: string, title: string, origin: string, status: string}>
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	public function listing(): array {
		$out = [];
		foreach ($this->loader->all() as $identifier => $declaration) {
			$identifier = (string) $identifier;
			if ($declaration['valid'] === true) {
				$out[] = $this->listingRow(identifier: $identifier, declaration: $declaration);
			}
		}

		return $out;
	}//end listing()

	/**
	 * One valid declaration as the provider listing shows it; the title falls back to the identifier.
	 *
	 * @param string               $identifier  The identifier.
	 * @param array<string, mixed> $declaration The valid declaration.
	 *
	 * @return array{identifier: string, title: string, origin: string, status: string}
	 */
	private function listingRow(string $identifier, array $declaration): array {
		$title = trim((string) ($declaration['entry']['title'] ?? ''));
		if ($title === '') {
			$title = $identifier;
		}

		return [
			'identifier' => $identifier,
			'title'      => $title,
			'origin'     => $declaration['app'],
			'status'     => $this->resolve(identifier: $identifier)['status'],
		];
	}//end listingRow()

	/**
	 * Every discovered declaration as an administrator reviews it: origin, status, host and rules.
	 *
	 * Unlike {@see self::listing()} this names the host and the full method+path rule set,
	 * because deciding on a declaration means reading what it would open. An invalid
	 * declaration is listed with the reason it admits nothing. `autoAdmitted` is true only
	 * for a narrowing declaration, which needs no decision.
	 *
	 * @return array<int, array<string, mixed>> Per declaration: identifier, title, origin, status, lane,
	 *         autoAdmitted, host, baseUrl, allowRules (method and pathPattern) and reason.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-novel-declaration-is-unusable-until-an-administrator-approves-it
	 */
	public function review(): array {
		$out = [];
		foreach ($this->loader->all() as $identifier => $declaration) {
			$out[] = $this->reviewRow(identifier: (string) $identifier, declaration: $declaration);
		}

		return $out;
	}//end review()

	/**
	 * One declaration as an administrator reviews it.
	 *
	 * @param string               $identifier  The identifier.
	 * @param array<string, mixed> $declaration The discovered declaration, valid or not.
	 *
	 * @return array<string, mixed> The review row.
	 */
	private function reviewRow(string $identifier, array $declaration): array {
		$entry   = $declaration['entry'];
		$baseUrl = self::stringField(entry: $entry, key: 'baseUrl');
		$reason  = '';
		if ($declaration['valid'] !== true) {
			$reason = $declaration['reason'];
		}

		return $this->reviewHead(identifier: $identifier, declaration: $declaration) + [
			'host'       => (string) (parse_url($baseUrl, PHP_URL_HOST) ?? ''),
			'baseUrl'    => $baseUrl,
			'allowRules' => $this->reviewRules(rules: ($entry['allowRules'] ?? [])),
			'reason'     => $reason,
		];
	}//end reviewRow()

	/**
	 * The first fields of a review row: who declared what, its status and lane.
	 *
	 * @param string               $identifier  The identifier.
	 * @param array<string, mixed> $declaration The discovered declaration, valid or not.
	 *
	 * @return array<string, mixed> Identifier, title, origin, status, lane and autoAdmitted.
	 */
	private function reviewHead(string $identifier, array $declaration): array {
		$lane  = self::laneOf(declaration: $declaration);
		$title = trim(self::stringField(entry: $declaration['entry'], key: 'title'));
		if ($title === '') {
			$title = $identifier;
		}

		return [
			'identifier'   => $identifier,
			'title'        => $title,
			'origin'       => $declaration['app'],
			'status'       => $this->resolve(identifier: $identifier)['status'],
			'lane'         => $lane,
			'autoAdmitted' => $lane === DeclarationValidator::LANE_NARROWING,
		];
	}//end reviewHead()

	/**
	 * The lane of a declaration as a review row shows it: empty for an invalid one.
	 *
	 * @param array<string, mixed> $declaration The discovered declaration, valid or not.
	 *
	 * @return string The lane.
	 */
	private static function laneOf(array $declaration): string {
		if ($declaration['valid'] !== true) {
			return '';
		}

		return $declaration['lane'];
	}//end laneOf()

	/**
	 * A string field of a declared entry, '' when it is absent or not a string.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param string               $key   The field.
	 *
	 * @return string
	 */
	private static function stringField(array $entry, string $key): string {
		if (is_string($entry[$key] ?? null) === false) {
			return '';
		}

		return $entry[$key];
	}//end stringField()

	/**
	 * The method+path rules of a declared entry, as written; anything that is not a rule is left out.
	 *
	 * @param mixed $rules The entry's `allowRules`.
	 *
	 * @return array<int, array{method: string, pathPattern: string}>
	 */
	private function reviewRules(mixed $rules): array {
		if (is_array($rules) === false) {
			return [];
		}

		return array_values(
			array_map(
				static fn (array $rule): array => ['method' => $rule['method'], 'pathPattern' => $rule['pathPattern']],
				array_filter($rules, self::isReviewableRule(...))
			)
		);
	}//end reviewRules()

	/**
	 * Whether a declared rule carries a string method and a string path pattern.
	 *
	 * @param mixed $rule A declared rule.
	 *
	 * @return bool
	 */
	private static function isReviewableRule(mixed $rule): bool {
		return is_array($rule) === true && is_string($rule['method'] ?? null) === true && is_string($rule['pathPattern'] ?? null) === true;
	}//end isReviewableRule()

	/**
	 * The app a declared identifier belongs to: the part before its first colon.
	 *
	 * Read from the identifier itself, so it still answers when the declaring app is
	 * disabled and its declaration can no longer be discovered.
	 *
	 * @param string $identifier The `<appId>:<localId>` identifier.
	 *
	 * @return string The declaring app, or '' for an identifier outside the declared space.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	public function declaringApp(string $identifier): string {
		if ($this->isDeclaredIdentifier(identifier: $identifier) === false) {
			return '';
		}

		return explode(':', $identifier, 2)[0];
	}//end declaringApp()

	/**
	 * The admitted provider entry of a declared identifier, or null when it is not admitted.
	 *
	 * @param string $identifier The `<appId>:<localId>` identifier.
	 *
	 * @return array<string, mixed>|null The entry, in the reviewed catalogue's shape.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function admittedEntry(string $identifier): ?array {
		return $this->resolve(identifier: $identifier)['entry'];
	}//end admittedEntry()

	/**
	 * The admission state the latest decision on the current digest gives.
	 *
	 * A decision on any other digest is stale (the declaration changed since), so it is
	 * ignored and the declaration is pending again.
	 *
	 * @param string $identifier The identifier.
	 * @param string $digest     The current digest of the declared entry.
	 *
	 * @return string The status.
	 */
	private function decidedStatus(string $identifier, string $digest): string {
		$latest = $this->latestDecision(identifier: $identifier, digest: $digest);
		if ($latest === null) {
			return self::STATUS_PENDING;
		}

		return (self::DECISIONS[(string)($latest['status'] ?? '')] ?? self::STATUS_PENDING);
	}//end decidedStatus()

	/**
	 * The latest decision taken on the given digest; of two at the same moment, the later recorded.
	 *
	 * @param string $identifier The identifier.
	 * @param string $digest     The current digest of the declared entry.
	 *
	 * @return array<string, mixed>|null The decision, or null when none is on this digest.
	 */
	private function latestDecision(string $identifier, string $digest): ?array {
		$onDigest = $this->decisionsOnDigest(identifier: $identifier, digest: $digest);
		$latest   = null;
		$latestAt = '';
		foreach ($onDigest as $decision) {
			$decidedAt = (string)($decision['decidedAt'] ?? '');
			if ($latest === null || strcmp($decidedAt, $latestAt) >= 0) {
				$latest   = $decision;
				$latestAt = $decidedAt;
			}
		}

		return $latest;
	}//end latestDecision()

	/**
	 * The decisions taken on the given digest.
	 *
	 * @param string $identifier The identifier.
	 * @param string $digest     The digest of the declared entry.
	 *
	 * @return array<int, array<string, mixed>> The decisions, keys kept.
	 */
	private function decisionsOnDigest(string $identifier, string $digest): array {
		return array_filter(
			$this->approvals->decisionsFor(identifier: $identifier),
			static fn (array $decision): bool => ($decision['declarationDigest'] ?? null) === $digest
		);
	}//end decisionsOnDigest()

	/**
	 * The catalogue-shaped entry of an admitted declaration.
	 *
	 * @param array<string, mixed> $declared The declared entry.
	 * @param string               $origin   The declaring app.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function providerEntry(array $declared, string $origin): array {
		return [
			'identifier'  => $declared['identifier'],
			'title'       => $declared['title'],
			'baseUrl'     => $declared['baseUrl'],
			'authScheme'  => $declared['authScheme'],
			'allowRules'  => array_map(
				static fn (array $rule): array => ['method' => $rule['method'], 'pathPattern' => $rule['pathPattern']],
				$declared['allowRules']
			),
			'inject_only' => false,
			'origin'      => $origin,
		];
	}//end providerEntry()
}//end class
