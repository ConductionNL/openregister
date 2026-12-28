<?php

/**
 * OpenRegister ProfileApplier
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\RedactionProfileApplierInterface;

/**
 * Chooses the redaction profile for one anonymisation ({@see ProfileResolver})
 * and applies its lists to the entities up for replacement.
 *
 * A profile that lists `redact` replaces only those entity types; one without
 * it replaces every type except those it lists under `keep`. An entity a term
 * rule pre-set to redact (`policyMatch`) is always replaced: a profile never
 * releases what the always list holds. A BSN and an SSN are one type.
 *
 * When nothing chose a profile (no name, no binding, no default) the Woo
 * fallback is reported but the reviewed entities are replaced as they stand,
 * so a run without a policy context keeps today's output.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */
final class ProfileApplier implements RedactionProfileApplierInterface {

	/**
	 * Entity types that are one type under two names.
	 */
	private const ALIASES = ['BSN' => 'SSN'];

	/**
	 * Constructor.
	 *
	 * @param RedactionProfileSourceInterface $profiles The redactionProfile objects.
	 * @param ProfileResolver                 $resolver The four-step choice.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RedactionProfileSourceInterface $profiles,
		private readonly ProfileResolver $resolver,
	) {
	}//end __construct()

	/**
	 * The entities to replace under the chosen profile, and which profile that is.
	 *
	 * @param array<int, array<string, mixed>> $entities      The entities up for replacement.
	 * @param array<string, mixed>             $policyContext The caller's `policyContext`.
	 * @param string|null                      $documentType  The file's own document type.
	 *
	 * @return array{
	 *     entities: array<int, array<string, mixed>>,
	 *     profile: array{slug: string, name: string, chosenBy: string, method: string, maskForms: array<string, string>}
	 * }
	 *
	 * @throws \InvalidArgumentException When the call names an unknown profile, or two profiles bind the type.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	#[\Override]
	public function apply(array $entities, array $policyContext, ?string $documentType=null): array {
		$chosen = $this->resolver->resolve(
			profiles: $this->profiles->redactionProfileObjects(),
			policyContext: $policyContext,
			fileDocumentType: $documentType
		);

		return [
			'entities' => array_values(self::kept(entities: $entities, chosen: $chosen)),
			'profile'  => self::summary(profile: $chosen['profile'], chosenBy: $chosen['chosenBy']),
		];
	}//end apply()

	/**
	 * The entities the chosen profile replaces: all of them under the fallback, else those it names.
	 *
	 * @param array<int, array<string, mixed>>                   $entities The entities up for replacement.
	 * @param array{profile: array<string, mixed>, chosenBy: string} $chosen   The resolver's choice.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function kept(array $entities, array $chosen): array {
		if ($chosen['chosenBy'] === ProfileResolver::BY_FALLBACK) {
			return $entities;
		}

		$profile = $chosen['profile'];
		return array_filter(
			$entities,
			static fn (array $entity): bool => self::replaces(profile: $profile, entity: $entity)
		);
	}//end kept()

	/**
	 * What apply() reports about the chosen profile.
	 *
	 * @param array<string, mixed> $profile  The chosen profile.
	 * @param string               $chosenBy How it was chosen.
	 *
	 * @return array{slug: string, name: string, chosenBy: string, method: string, maskForms: array<string, string>}
	 */
	private static function summary(array $profile, string $chosenBy): array {
		return [
			'slug'      => self::slugOf(profile: $profile),
			'name'      => (string) ($profile['name'] ?? ''),
			'chosenBy'  => $chosenBy,
			'method'    => (string) ($profile['method'] ?? 'placeholder'),
			'maskForms' => self::maskFormsOf(profile: $profile),
		];
	}//end summary()

	/**
	 * Whether the profile replaces this entity.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param array<string, mixed> $entity  The entity.
	 *
	 * @return bool
	 */
	private static function replaces(array $profile, array $entity): bool {
		if (trim((string) ($entity['policyMatch'] ?? '')) !== '') {
			return true;
		}

		$type   = self::typeOf(type: $entity['entityType'] ?? '');
		$redact = self::types(list: $profile['redact'] ?? []);
		if ($redact !== []) {
			return in_array($type, $redact, true);
		}

		return in_array($type, self::types(list: $profile['keep'] ?? []), true) === false;
	}//end replaces()

	/**
	 * A list of entity types, upper-cased and trimmed.
	 *
	 * @param mixed $list The profile's list.
	 *
	 * @return array<int, string>
	 */
	private static function types(mixed $list): array {
		$types = [];
		foreach ((array) $list as $type) {
			$type = self::typeOf(type: $type);
			if ($type !== '') {
				$types[] = $type;
			}
		}

		return $types;
	}//end types()

	/**
	 * The profile's mask form per entity type.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return array<string, string>
	 */
	private static function maskFormsOf(array $profile): array {
		$forms = [];
		foreach ((array) ($profile['maskForms'] ?? []) as $type => $form) {
			if (is_string($form) === true && trim($form) !== '') {
				$forms[self::typeOf(type: $type)] = trim($form);
			}
		}

		return $forms;
	}//end maskFormsOf()

	/**
	 * One entity type, upper-cased, trimmed and with its alias resolved.
	 *
	 * @param mixed $type The type.
	 *
	 * @return string
	 */
	private static function typeOf(mixed $type): string {
		$type = strtoupper(trim((string) $type));

		return (self::ALIASES[$type] ?? $type);
	}//end typeOf()

	/**
	 * The profile's slug, from `@self` or the object itself.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string
	 */
	private static function slugOf(array $profile): string {
		$self = $profile['@self'] ?? [];
		if (is_array($self) === true && is_string($self['slug'] ?? null) === true) {
			return $self['slug'];
		}

		return (string) ($profile['slug'] ?? '');
	}//end slugOf()
}//end class
