<?php

/**
 * Guards 3 and 4 of the credential broker: the path a caller asks for, the provider's allow-rules and the host lock.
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
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * Checks the outbound path, matches it against the provider's allow-rules and locks the URL to the provider host.
 *
 * Moved out of CredentialBrokerService unchanged. A refusal is logged with its real reason and thrown as the
 * static CredentialAccessDeniedException, exactly as the broker did.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class BrokerCallGuard {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for secret-free denial reasons.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Normalise and validate a caller-supplied path (reject `..`, require a single leading `/`).
	 *
	 * Returns the query-stripped, single-decoded path used for allow-rule matching.
	 *
	 * The query is split off at the first LITERAL `?` of the raw path, the
	 * same place the HTTP client splits the URL it sends. A percent-encoded
	 * `?` or `#` in the path part, or a literal `#`, is refused (#4653): the
	 * check would otherwise see the path cut at the decoded separator while the
	 * outbound call keeps the rest (`/search/code%3F/../../user/keys` matched
	 * `/search/code` and reached `/user/keys`). With the separators refused, the
	 * single decode of the sent path part IS the matched path.
	 *
	 * @param string $path The caller-supplied path.
	 *
	 * @return string The normalised path for matching.
	 *
	 * @throws CredentialAccessDeniedException When the path is empty, protocol-relative, carries an encoded
	 *                                         query or fragment separator, or contains traversal.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function normalisePath(string $path): string {
		if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') === true) {
			$this->deny(reason: 'path must be a single-slash-rooted relative path', credentialId: '');
		}

		$rawPathPart = $this->rawPathPart(path: $path);
		$this->refuseHiddenSeparators(rawPathPart: $rawPathPart);

		// Single-decode, then reject traversal in the decoded form.
		$matchPath = rawurldecode($rawPathPart);

		// Traversal is a path SEGMENT equal to `..`, not the substring `..`
		// appearing anywhere.
		//
		// The substring test rejected legitimate paths whose segments merely
		// contain dots — GitHub's diff endpoint is `/repos/{o}/{r}/compare/
		// {base}...{head}`, so EVERY commit comparison was denied as traversal.
		// That is not a cosmetic refusal: `hydra-flows-first-port` task 2.5
		// makes "diff the produced tree against the base before moving the ref"
		// a mandatory rail on the commit-by-API path, precisely because
		// `base_tree` overwrites rather than merges and a tree built against a
		// moved base silently reverts files while producing a clean-looking
		// commit. The rail could not be built at all while this guard stood.
		//
		// The security property is unchanged, and is checked both ways in the
		// tests: `/a/../b` and `/a/%2e%2e/b` are still denied, because a
		// traversal always presents as a segment that IS `..` once decoded.
		// A segment like `..b`, `a..b` or `...` is a literal name and never
		// walks anywhere. Double-encoding is unaffected: `%252e%252e` single-
		// decodes to `%2e%2e`, which is not `..`, exactly as before.
		if (in_array('..', explode('/', $matchPath), true) === true) {
			$this->deny(reason: 'path contains traversal', credentialId: '');
		}

		return $matchPath;
	}//end normalisePath()

	/**
	 * Refuse a literal `#` or a percent-encoded `?` or `#` in the path part (#4653).
	 *
	 * See {@see normalisePath()}: with these refused, the single decode of the sent path part is the matched path.
	 *
	 * @param string $rawPathPart The path before its first literal `?`.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the path part carries such a separator.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function refuseHiddenSeparators(string $rawPathPart): void {
		if (str_contains($rawPathPart, '#') === true || preg_match('/%(3f|23)/i', $rawPathPart) === 1) {
			$this->deny(reason: 'path contains an encoded query or fragment separator', credentialId: '');
		}
	}//end refuseHiddenSeparators()

	/**
	 * The part of a caller path before its first literal `?`, as the outbound URL is split.
	 *
	 * @param string $path The caller-supplied path.
	 *
	 * @return string The path without its query string.
	 */
	private function rawPathPart(string $path): string {
		$queryPos = strpos($path, '?');
		if ($queryPos === false) {
			return $path;
		}

		return substr($path, 0, $queryPos);
	}//end rawPathPart()

	/**
	 * Guard 3 — assert method + normalised path match one of the provider's allow-rules.
	 *
	 * @param BrokerCallRun $run The admitted call: its catalogue provider entry, upper-cased HTTP method, normalised
	 *                           path (query stripped) and credential UUID (for logging).
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When no allow-rule matches.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function assertRuleAllowed(BrokerCallRun $run): void {
		$method = $run->method;
		$matchPath = $run->matchPath;
		$rules = ($run->provider['allowRules'] ?? []);
		if (is_array($rules) === true) {
			foreach ($rules as $rule) {
				if ($this->ruleAllows(rule: $rule, method: $method, matchPath: $matchPath) === true) {
					return;
				}
			}
		}

		$this->deny(reason: 'no allow-rule matches ' . $method . ' ' . $matchPath, credentialId: $run->credentialId);
	}//end assertRuleAllowed()

	/**
	 * Whether one allow-rule names the method and a path pattern that matches the path.
	 *
	 * @param mixed  $rule      The allow-rule from the provider entry.
	 * @param string $method    The upper-cased HTTP method.
	 * @param string $matchPath The normalised path, query stripped.
	 *
	 * @return bool
	 */
	private function ruleAllows(mixed $rule, string $method, string $matchPath): bool {
		if (is_array($rule) === false) {
			return false;
		}

		$rulePattern = (string)($rule['pathPattern'] ?? '');
		return strtoupper((string)($rule['method'] ?? '')) === $method && $rulePattern !== '' && fnmatch($rulePattern, $matchPath) === true;
	}//end ruleAllows()

	/**
	 * Guard 4 — build the resolved URL and verify its host equals the provider host.
	 *
	 * The caller supplies only a path; the URL is `baseUrl . path`. The host of the
	 * resolved URL MUST equal the host of `baseUrl` — defence-in-depth against a path
	 * that tries to smuggle a new authority.
	 *
	 * @param BrokerCallRun $run The admitted call: its catalogue provider entry, caller-supplied path (with any query),
	 *                           credential UUID (for logging) and the credential object's data, for an entry whose
	 *                           host is per credential.
	 *
	 * @return string The host-locked resolved URL.
	 *
	 * @throws CredentialAccessDeniedException When the resolved host does not match the base host.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function resolveAndLockUrl(BrokerCallRun $run): string {
		$baseUrl = $this->baseUrlFor(run: $run);
		$resolvedUrl = $baseUrl . $run->path;

		$baseHost = parse_url($baseUrl, PHP_URL_HOST);
		$resolvedHost = parse_url($resolvedUrl, PHP_URL_HOST);
		if (is_string($baseHost) === false || $baseHost === '' || $resolvedHost !== $baseHost) {
			$this->deny(reason: 'host-lock violation for provider host "' . (string)$baseHost . '"', credentialId: $run->credentialId);
		}

		return $resolvedUrl;
	}//end resolveAndLockUrl()

	/**
	 * Resolve the base URL a call is host-locked to.
	 *
	 * Almost every entry declares a fixed `baseUrl`. The two whose API host belongs
	 * to the connected ACCOUNT rather than to the provider declare
	 * `baseUrlFrom: "instanceBaseUrl"` instead, and the host then comes from the
	 * credential itself. That MOVES the lock rather than removing it: the value was
	 * validated and pinned at mint and cannot be edited afterwards, so the credential
	 * is locked to one host for its whole life, and every allow-rule still applies.
	 *
	 * @param BrokerCallRun $run The admitted call: its catalogue provider entry, the credential object's serialised
	 *                           data and the credential UUID (for logging).
	 *
	 * @return string The base URL to resolve the caller's path against.
	 *
	 * @throws CredentialAccessDeniedException When a per-credential host is required and is missing or unsafe.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	private function baseUrlFor(BrokerCallRun $run): string {
		$from = trim((string)($run->provider['baseUrlFrom'] ?? ''));
		if ($from === '') {
			return (string)($run->provider['baseUrl'] ?? '');
		}

		if ($from !== 'instanceBaseUrl') {
			$this->deny(reason: 'unsupported baseUrlFrom "' . $from . '"', credentialId: $run->credentialId);
		}

		try {
			return OAuth2InstanceOrigin::normalise(candidate: (string)($run->data['instanceBaseUrl'] ?? ''));
		} catch (InvalidArgumentException $badHost) {
			$this->deny(reason: 'per-credential host is unusable: ' . $badHost->getMessage(), credentialId: $run->credentialId);
		}
	}//end baseUrlFor()

	/**
	 * Log the real reason and refuse with the static message.
	 *
	 * @param string $reason       The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID (for correlation), or empty.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
