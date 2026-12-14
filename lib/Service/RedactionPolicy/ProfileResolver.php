<?php

/**
 * Chooses the redaction profile a detection or anonymise run applies.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use InvalidArgumentException;

/**
 * The four-step choice of REQ-RPD-006, over the `redactionProfile` objects the caller's organisation sees.
 *
 * In this order: the profile named in the call, the profile bound to the
 * document type (the call's `policyContext.documentType`, else the file's
 * metadata `documentType`), the organisation's default, the shipped Woo
 * profile. An inactive profile never applies, and a base profile a local
 * profile `overrides` is replaced by it. A name the caller gives that no
 * profile carries is refused rather than quietly replaced by another
 * profile, and so is a document type two profiles are bound to.
 *
 * It reads nothing itself: the caller passes the profiles it may see, so the
 * organisation boundary is the read's, not this class's.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
 */
final class ProfileResolver {

	public const BY_NAME = 'named';

	public const BY_DOCUMENT_TYPE = 'documentType';

	public const BY_DEFAULT = 'organisationDefault';

	public const BY_FALLBACK = 'woo';

	/**
	 * The slug of the shipped Woo profile.
	 */
	public const WOO_SLUG = 'woo';

	/**
	 * The shipped Woo profile, for an instance whose register lost it.
	 *
	 * @var array<string, mixed>
	 */
	public const WOO_PROFILE = [
		'slug'   => self::WOO_SLUG,
		'name'   => 'Woo',
		'redact' => ['PERSON', 'BSN', 'PHONE', 'EMAIL', 'IBAN', 'ADDRESS'],
		'keep'   => ['ORGANIZATION', 'LOCATION', 'DATE'],
		'method' => 'placeholder',
		'layer'  => 'base',
	];

	/**
	 * The profile a run applies, and which step chose it.
	 *
	 * @param array<int, array<string, mixed>> $profiles         The `redactionProfile` objects the caller sees.
	 * @param array<string, mixed>             $policyContext    The call's `policyContext`: `profile`, `documentType`.
	 * @param string|null                      $fileDocumentType The file's metadata `documentType`, if any.
	 *
	 * @return array{profile: array<string, mixed>, chosenBy: string} The profile and the step that chose it.
	 *
	 * @throws InvalidArgumentException When the named profile does not exist or two profiles bind the document type.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
	 */
	public function resolve(array $profiles, array $policyContext, ?string $fileDocumentType=null): array {
		$applicable = self::applicable(profiles: $profiles);

		$named = trim((string) ($policyContext['profile'] ?? ''));
		if ($named !== '') {
			return ['profile' => self::named(profiles: $applicable, name: $named), 'chosenBy' => self::BY_NAME];
		}

		$documentType = trim((string) ($policyContext['documentType'] ?? $fileDocumentType ?? ''));
		$bound        = self::boundTo(profiles: $applicable, documentType: $documentType);
		if ($bound !== null) {
			return ['profile' => $bound, 'chosenBy' => self::BY_DOCUMENT_TYPE];
		}

		$default = self::organisationDefault(profiles: $applicable);
		if ($default !== null) {
			return ['profile' => $default, 'chosenBy' => self::BY_DEFAULT];
		}

		return ['profile' => self::woo(profiles: $applicable), 'chosenBy' => self::BY_FALLBACK];
	}//end resolve()

	/**
	 * The document types a profile binds that another applicable profile already binds.
	 *
	 * For the save check: two profiles binding one document type in one
	 * organisation leave the choice to chance, so the second is refused.
	 *
	 * @param array<string, mixed>             $profile The profile being saved.
	 * @param array<int, array<string, mixed>> $others  The organisation's other profiles.
	 *
	 * @return array<string, string> Document type => slug (else uuid) of the profile that already binds it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
	 */
	public function bindingConflicts(array $profile, array $others): array {
		if (($profile['active'] ?? true) === false) {
			return [];
		}

		$own       = self::identityOf(profile: $profile);
		$conflicts = [];
		foreach (self::applicable(profiles: $others) as $other) {
			if ($own !== '' && self::identityOf(profile: $other) === $own) {
				continue;
			}

			$shared    = array_intersect(self::documentTypesOf(profile: $profile), self::documentTypesOf(profile: $other));
			$conflicts = array_replace($conflicts, array_fill_keys($shared, self::identityOf(profile: $other)));
		}

		return $conflicts;
	}//end bindingConflicts()

	/**
	 * The profiles that may apply: active, and not a base profile a local one overrides.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profiles.
	 *
	 * @return array<int, array<string, mixed>> The applicable profiles, in their given order.
	 */
	private static function applicable(array $profiles): array {
		$overridden = self::overriddenSlugs(profiles: $profiles);
		$applicable = [];
		foreach ($profiles as $profile) {
			if (self::applies(profile: $profile, overridden: $overridden) === true) {
				$applicable[] = $profile;
			}
		}

		return $applicable;
	}//end applicable()

	/**
	 * The slugs of the base profiles a local profile overrides.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profiles.
	 *
	 * @return array<int, string> The overridden slugs.
	 */
	private static function overriddenSlugs(array $profiles): array {
		$overridden = [];
		foreach ($profiles as $profile) {
			$overrides = trim((string) ($profile['overrides'] ?? ''));
			if ($overrides !== '' && ($profile['layer'] ?? 'local') === 'local') {
				$overridden[] = $overrides;
			}
		}

		return $overridden;
	}//end overriddenSlugs()

	/**
	 * Whether a profile may apply: active, and not a base profile a local one overrides.
	 *
	 * @param array<string, mixed> $profile    The profile.
	 * @param array<int, string>   $overridden The slugs local profiles override.
	 *
	 * @return bool True when it may apply.
	 */
	private static function applies(array $profile, array $overridden): bool {
		if (($profile['active'] ?? true) === false) {
			return false;
		}

		return ($profile['layer'] ?? 'local') !== 'base' || in_array(self::slugOf(profile: $profile), $overridden, true) === false;
	}//end applies()

	/**
	 * The profile a call names, by slug, else by name.
	 *
	 * @param array<int, array<string, mixed>> $profiles The applicable profiles.
	 * @param string                           $name     The name or slug in the call.
	 *
	 * @return array<string, mixed> The profile.
	 *
	 * @throws InvalidArgumentException When no applicable profile carries it.
	 */
	private static function named(array $profiles, string $name): array {
		$profile = self::withSlug(profiles: $profiles, slug: $name) ?? self::withName(profiles: $profiles, name: $name);
		if ($profile !== null) {
			return $profile;
		}

		if ($name === self::WOO_SLUG) {
			return self::woo(profiles: $profiles);
		}

		throw new InvalidArgumentException(sprintf('There is no redaction profile "%s".', $name));
	}//end named()

	/**
	 * The first profile with this slug, or null.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profiles.
	 * @param string                           $slug     The slug.
	 *
	 * @return array<string, mixed>|null The profile, or null.
	 */
	private static function withSlug(array $profiles, string $slug): ?array {
		foreach ($profiles as $profile) {
			if (self::slugOf(profile: $profile) === $slug) {
				return $profile;
			}
		}

		return null;
	}//end withSlug()

	/**
	 * The first profile with this name, or null.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profiles.
	 * @param string                           $name     The name.
	 *
	 * @return array<string, mixed>|null The profile, or null.
	 */
	private static function withName(array $profiles, string $name): ?array {
		foreach ($profiles as $profile) {
			if ((string) ($profile['name'] ?? '') === $name) {
				return $profile;
			}
		}

		return null;
	}//end withName()

	/**
	 * The one profile bound to a document type, or null when none is.
	 *
	 * @param array<int, array<string, mixed>> $profiles     The applicable profiles.
	 * @param string                           $documentType The document type; '' when unknown.
	 *
	 * @return array<string, mixed>|null The profile.
	 *
	 * @throws InvalidArgumentException When two profiles are bound to it.
	 */
	private static function boundTo(array $profiles, string $documentType): ?array {
		if ($documentType === '') {
			return null;
		}

		$bound = array_values(
			array_filter($profiles, static fn (array $profile): bool => in_array($documentType, self::documentTypesOf(profile: $profile), true))
		);
		if (count($bound) > 1) {
			throw new InvalidArgumentException(sprintf('%d redaction profiles are bound to document type "%s"; one may be.', count($bound), $documentType));
		}

		return ($bound[0] ?? null);
	}//end boundTo()

	/**
	 * The organisation's default profile: a local one before a base one, then the lowest uuid.
	 *
	 * @param array<int, array<string, mixed>> $profiles The applicable profiles.
	 *
	 * @return array<string, mixed>|null The profile.
	 */
	private static function organisationDefault(array $profiles): ?array {
		$defaults = array_values(array_filter($profiles, static fn (array $profile): bool => ($profile['isDefault'] ?? false) === true));
		usort(
			$defaults,
			static fn (array $one, array $two): int => [($one['layer'] ?? 'local') === 'base', self::identityOf(profile: $one)]
				<=> [($two['layer'] ?? 'local') === 'base', self::identityOf(profile: $two)]
		);

		return ($defaults[0] ?? null);
	}//end organisationDefault()

	/**
	 * The shipped Woo profile as the register holds it, else as shipped.
	 *
	 * @param array<int, array<string, mixed>> $profiles The applicable profiles.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private static function woo(array $profiles): array {
		foreach ($profiles as $profile) {
			if (self::slugOf(profile: $profile) === self::WOO_SLUG) {
				return $profile;
			}
		}

		return self::WOO_PROFILE;
	}//end woo()

	/**
	 * The document types a profile binds, trimmed and without empties.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return array<int, string> The document types.
	 */
	private static function documentTypesOf(array $profile): array {
		$types = array_map(static fn (mixed $type): string => trim((string) $type), (array) ($profile['documentTypes'] ?? []));

		return array_values(array_unique(array_filter($types, static fn (string $type): bool => $type !== '')));
	}//end documentTypesOf()

	/**
	 * A profile's slug from `@self` or its own field.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string The slug; '' when it has none.
	 */
	private static function slugOf(array $profile): string {
		return (string) (((array) ($profile['@self'] ?? []))['slug'] ?? $profile['slug'] ?? '');
	}//end slugOf()

	/**
	 * What names a profile in a refusal and orders defaults: its uuid, else its slug.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string The identity; '' when it has none.
	 */
	private static function identityOf(array $profile): string {
		$self = (array) ($profile['@self'] ?? []);

		return (string) ($self['uuid'] ?? $self['id'] ?? $profile['uuid'] ?? $profile['id'] ?? self::slugOf(profile: $profile));
	}//end identityOf()
}//end class
