<?php

/**
 * How a leaf app's organisation maps onto an OpenRegister organisation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Command\Support\CommandOptions;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use DateTime;
use OCA\OpenRegister\Db\Organisation;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Identifier normalising, merge-target choice and field mapping for the adoption
 * of leaf organisations: pure functions, without the command's state.
 *
 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
 */
final class LeafOrganisationMapping {
	/**
	 * The legal identifiers a match may be made on, in precedence order.
	 *
	 * A name is deliberately absent. Two organisations sharing a name are
	 * routine; two sharing an OIN are the same body.
	 *
	 * @var array<int, string>
	 */
	private const LEGAL_IDENTIFIERS = ['oin', 'rsin', 'kvk'];

	/**
	 * Leaf property name to Organisation setter suffix.
	 *
	 * Only properties Organisation actually declares are listed. Anything the
	 * leaf schema carries beyond these is reported rather than dropped quietly,
	 * because a property OR does not declare is a property OR discards.
	 *
	 * @var array<string, string>
	 */
	private const FIELD_MAP = [
		'name' => 'Name',
		'summary' => 'Summary',
		'description' => 'Description',
		'oin' => 'Oin',
		'tooi' => 'Tooi',
		'rsin' => 'Rsin',
		'kvk' => 'Kvk',
		'pki' => 'Pki',
		'image' => 'Image',
		'type' => 'Type',
		'status' => 'Status',
		'registrationStatus' => 'RegistrationStatus',
	];

	/**
	 * Normalise a legal identifier for comparison.
	 *
	 * The same OIN is written with and without spaces and dots depending on who
	 * typed it, so a literal comparison misses matches that are plainly the same
	 * body. Everything that is not a letter or a digit is dropped.
	 *
	 * @param mixed $value The stored identifier.
	 *
	 * @return string The comparable form, or '' when there is nothing to compare.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function normaliseIdentifier(mixed $value): string {
		if (is_string($value) === false && is_int($value) === false) {
			return '';
		}

		$stripped = preg_replace('/[^a-z0-9]/i', '', (string)$value);
		if (is_string($stripped) === false) {
			return '';
		}

		return strtolower($stripped);
	}//end normaliseIdentifier()

	/**
	 * Find the organisation this row is the same legal entity as, if any.
	 *
	 * Matching runs on OIN, then RSIN, then KVK, and stops at the first
	 * identifier the row actually carries. A name is never matched on: two
	 * organisations sharing a name are routine, and collapsing them would
	 * destroy data that no later step can recover.
	 *
	 * Among several matches the LOWEST id is canonical, so a repeated run
	 * chooses the same survivor. A candidate that was itself merged away is
	 * deprioritised rather than excluded: pointing at it still resolves,
	 * because the resolver walks the chain.
	 *
	 * @param array<string, mixed>                     $row      The leaf row's fields.
	 * @param array<int, array<string, mixed>>         $existing Candidate organisations.
	 *
	 * @return array<string, mixed>|null The organisation to merge into, or null.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function findMergeTarget(array $row, array $existing): ?array {
		foreach (self::legalIdentifiers(row: $row) as $field => $needle) {
			$target = self::canonicalCandidate(
				matches: array_filter(
					$existing,
					static fn (array $candidate): bool => self::normaliseIdentifier(value: ($candidate[$field] ?? null)) === $needle
				)
			);
			if ($target !== null) {
				return $target;
			}
		}

		return null;
	}//end findMergeTarget()

	/**
	 * The row's comparable legal identifiers, in the order they are tried.
	 *
	 * @param array<string, mixed> $row The leaf row.
	 *
	 * @return array<string, string> Normalised identifier per field, without empty ones.
	 */
	private static function legalIdentifiers(array $row): array {
		$needles = [];
		foreach (self::LEGAL_IDENTIFIERS as $field) {
			$needle = self::normaliseIdentifier(value: ($row[$field] ?? null));
			if ($needle !== '') {
				$needles[$field] = $needle;
			}
		}

		return $needles;
	}//end legalIdentifiers()

	/**
	 * The canonical one of the candidates sharing an identifier: live before merged-away, then lowest id.
	 *
	 * @param array<array-key, array<string, mixed>> $matches The candidates sharing the identifier.
	 *
	 * @return array<string, mixed>|null The canonical candidate, or null when there is none.
	 */
	private static function canonicalCandidate(array $matches): ?array {
		if ($matches === []) {
			return null;
		}

		$matches = array_values($matches);
		usort($matches, self::compareCandidates(...));

		return $matches[0];
	}//end canonicalCandidate()

	/**
	 * Order candidates: live before merged-away, then lowest id first.
	 *
	 * @param array<string, mixed> $a A candidate.
	 * @param array<string, mixed> $b Another candidate.
	 *
	 * @return int The comparison result.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function compareCandidates(array $a, array $b): int {
		$aMerged = (int)(($a['mergedInto'] ?? null) !== null);
		$bMerged = (int)(($b['mergedInto'] ?? null) !== null);

		if ($aMerged !== $bMerged) {
			return ($aMerged <=> $bMerged);
		}

		return ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
	}//end compareCandidates()

	/**
	 * The leaf properties Organisation has nowhere to put.
	 *
	 * OpenRegister discards a property its schema does not declare, and it does
	 * so with a 200 and the object back, so an adoption that loses fields looks
	 * exactly like one that did not. Naming them is the whole point.
	 *
	 * @param array<string, mixed> $row The leaf row's fields.
	 *
	 * @return array<int, string> The property names that will not be carried over.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function undeclaredProperties(array $row): array {
		$dropped = [];
		foreach (array_keys($row) as $property) {
			if (self::isReservedProperty(property: $property) === true) {
				continue;
			}

			if (isset(self::FIELD_MAP[$property]) === true) {
				continue;
			}

			$dropped[] = $property;
		}

		sort($dropped);

		return $dropped;
	}//end undeclaredProperties()

	/**
	 * Whether a property is metadata or an identity key, never carried as a field.
	 *
	 * @param mixed $property The property name.
	 *
	 * @return bool True for `@`-prefixed names, `id` and `uuid`.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function isReservedProperty(mixed $property): bool {
		return (str_starts_with($property, '@') === true || $property === 'id' || $property === 'uuid');
	}//end isReservedProperty()

	/**
	 * Flatten an object row into a plain field map.
	 *
	 * @param mixed $row The row as the object reader returned it.
	 *
	 * @return array<string, mixed> The fields, with the uuid resolved.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function toFields(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return [];
		}

		$row['uuid'] = self::resolveUuid(row: $row);

		return $row;
	}//end toFields()

	/**
	 * The row's uuid: from `@self` first, then from the row itself.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid, or '' when the row carries none.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function resolveUuid(array $row): string {
		$self = ($row['@self'] ?? []);
		$uuid = '';
		if (is_array($self) === true) {
			$uuid = (string)($self['uuid'] ?? ($self['id'] ?? ''));
		}

		if ($uuid === '') {
			$uuid = (string)($row['uuid'] ?? ($row['id'] ?? ''));
		}

		return $uuid;
	}//end resolveUuid()

	/**
	 * Build the Organisation to insert for one leaf row.
	 *
	 * @param array<string, mixed>      $fields      The leaf row's fields.
	 * @param array<string, mixed>|null $mergeTarget The organisation to merge into, if any.
	 *
	 * @return Organisation The organisation, not yet persisted.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function buildOrganisation(array $fields, ?array $mergeTarget = null): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid((string)$fields['uuid']);

		self::applyFields(organisation: $organisation, fields: $fields);

		// A slug is derived from the uuid rather than the name. Two adopted rows
		// can legitimately share a name, and a name-derived slug would collide.
		$organisation->setSlug('adopted-' . substr((string)$fields['uuid'], 0, 36));

		if ($mergeTarget !== null) {
			$organisation->setMergedInto((string)$mergeTarget['uuid']);
			$organisation->setMergedAt(new DateTime());
		}

		return $organisation;
	}//end buildOrganisation()

	/**
	 * Copy every declared, non-empty scalar field onto the organisation.
	 *
	 * @param Organisation         $organisation The organisation being built.
	 * @param array<string, mixed> $fields       The leaf row's fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function applyFields(Organisation $organisation, array $fields): void {
		foreach (self::FIELD_MAP as $property => $suffix) {
			$value = ($fields[$property] ?? null);
			if ($value === null || $value === '') {
				continue;
			}

			if (is_scalar($value) === false) {
				continue;
			}

			$organisation->{'set' . $suffix}((string)$value);
		}
	}//end applyFields()

	/**
	 * Reduce an Organisation to the fields matching needs.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array<string, mixed> The candidate record.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function toCandidate(Organisation $organisation): array {
		return [
			'id' => (int)$organisation->getId(),
			'uuid' => (string)$organisation->getUuid(),
			'oin' => $organisation->getOin(),
			'rsin' => $organisation->getRsin(),
			'kvk' => $organisation->getKvk(),
			'mergedInto' => $organisation->getMergedInto(),
		];
	}//end toCandidate()
}//end class
