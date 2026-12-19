<?php

/**
 * CredentialProviderListings — the provider picker's view of the credential catalogue.
 *
 * Builds the `GET /api/credentials/providers` listing: the reviewed catalogue plus the
 * app-declared providers, identifier/title/kind/origin/status only. Allow-rules, hosts
 * and endpoints never leave this class (they are an internal guardrail).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;

/**
 * The provider listing behind the credential settings picker.
 */
final class CredentialProviderListings {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services (catalogue, declared layer, l10n).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Every provider the picker offers: the reviewed catalogue first, then the app-declared ones.
	 *
	 * @return array<int, array<string, mixed>> The listings.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	public function all(): array {
		return array_merge($this->catalogueListings(), $this->declaredProviderListings());
	}//end all()

	/**
	 * The reviewed catalogue's providers as the picker sees them, malformed entries left out.
	 *
	 * @return array<int, array<string, mixed>> The listings.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function catalogueListings(): array {
		$out = [];
		foreach ($this->services->vault->catalogue->all() as $entry) {
			$listed = $this->providerListing(entry: $entry);
			if ($listed !== null) {
				$out[] = $listed;
			}
		}

		return $out;
	}//end catalogueListings()

	/**
	 * The app-declared providers as the picker sees them: identifier, title, origin and status.
	 *
	 * The declaring app is the origin. Host and allow-rules stay behind, exactly as they do
	 * for the reviewed catalogue; a declared provider is always a plain secret proxy entry.
	 *
	 * @return array<int, array<string, mixed>> The listings, empty without the declaration layer.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function declaredProviderListings(): array {
		$declared = $this->services->vault->declared;
		if ($declared === null) {
			return [];
		}

		$out = [];
		foreach ($declared->listing() as $listing) {
			$out[] = $this->declaredListing(listing: $listing);
		}

		return $out;
	}//end declaredProviderListings()

	/**
	 * One app-declared provider as the picker sees it: always a plain secret proxy entry.
	 *
	 * @param array<string, mixed> $listing The resolver's listing of the provider.
	 *
	 * @return array<string, mixed> `{identifier, title, kind, requiresInstanceBaseUrl, preview, origin, status}`.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function declaredListing(array $listing): array {
		return [
			'identifier' => $listing['identifier'],
			'title' => $listing['title'],
			'kind' => 'secret',
			'requiresInstanceBaseUrl' => false,
			'preview' => false,
			'origin' => $listing['origin'],
			'status' => $listing['status'],
		];
	}//end declaredListing()

	/**
	 * One catalogue entry as the provider picker sees it, or null for a malformed one.
	 *
	 * @param mixed $entry The catalogue entry.
	 *
	 * @return array<string, mixed>|null `{identifier, title, kind, requiresInstanceBaseUrl, preview, origin, status, icon?}`, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function providerListing(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$identifier = (string)($entry['identifier'] ?? '');
		if ($identifier === '') {
			return null;
		}

		$listing = $this->catalogueListing(entry: $entry, identifier: $identifier);
		$icon = $this->providerIcon(entry: $entry);
		if ($icon !== null) {
			$listing['icon'] = $icon;
		}

		return $listing;
	}//end providerListing()

	/**
	 * The picker fields of one well-formed catalogue entry, without its icon.
	 *
	 * `kind` and `requiresInstanceBaseUrl` are the two things a picker needs to know to
	 * offer the right form, and neither is a secret: one says which shape of credential
	 * this provider takes, the other says whether the person has to name their own server.
	 * The allow-rules and the endpoints stay behind, as they always have: they are an
	 * internal guardrail, and publishing them would tell a caller exactly which paths to probe.
	 *
	 * @param array<string, mixed> $entry      The catalogue entry.
	 * @param string               $identifier The entry's identifier.
	 *
	 * @return array<string, mixed> `{identifier, title, kind, requiresInstanceBaseUrl, preview, origin, status}`.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-the-provider-listing-exposes-origin-and-status-but-never-allow-rules
	 */
	private function catalogueListing(array $entry, string $identifier): array {
		return [
			'identifier' => $identifier,
			'title' => $this->providerTitle(entry: $entry, identifier: $identifier),
			'kind' => $this->providerKind(entry: $entry),
			'requiresInstanceBaseUrl' => (trim((string)($entry['baseUrlFrom'] ?? '')) !== ''),
			'preview' => (($entry['preview'] ?? false) === true),
			'origin' => 'catalogue',
			'status' => DeclaredProviderResolver::STATUS_ADMITTED,
		];
	}//end catalogueListing()

	/**
	 * The shape of credential a catalogue entry takes, as the picker's form needs it.
	 *
	 * `client-credentials` tells the form to ask for a client id beside the secret;
	 * anything not recognised is a plain secret.
	 *
	 * @param array<string, mixed> $entry The catalogue entry.
	 *
	 * @return string `secret`, `oauth2-token-set` or `client-credentials`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function providerKind(array $entry): string {
		$kind = trim((string)($entry['kind'] ?? ''));
		if (in_array($kind, ['oauth2-token-set', 'client-credentials'], true) === true) {
			return $kind;
		}

		return 'secret';
	}//end providerKind()

	/**
	 * The icon the Credentials pane draws in a provider's tile, or null.
	 *
	 * Presentation only: an SVG path (24x24) from the shipped catalogue. Anything else is left out,
	 * so the tile keeps the provider's first letter (dossiq#5363).
	 *
	 * @param array<string, mixed> $entry The catalogue entry.
	 *
	 * @return string|null The SVG path, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function providerIcon(array $entry): ?string {
		$icon = $entry['icon'] ?? null;
		if (is_string($icon) === false || preg_match('/^[Mm][0-9MmLlHhVvCcSsQqTtAaZz.,\s-]+$/', $icon) !== 1) {
			return null;
		}

		return $icon;
	}//end providerIcon()

	/**
	 * The title a person reads for one catalogue entry, in their own language.
	 *
	 * The catalogue holds the English source title; the backend l10n bundle
	 * (`l10n/<locale>.json`) carries its translation. An entry with no title
	 * falls back to its identifier, which is never translated.
	 *
	 * @param array<string, mixed> $entry      The catalogue entry.
	 * @param string               $identifier The entry's identifier.
	 *
	 * @return string The translated title, or the identifier.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function providerTitle(array $entry, string $identifier): string {
		$title = trim((string)($entry['title'] ?? ''));
		if ($title === '') {
			return $identifier;
		}

		if ($this->services->platform->l10n === null) {
			return $title;
		}

		return $this->services->platform->l10n->t($title);
	}//end providerTitle()
}//end class
