<?php

/**
 * RegisterSchemaCompleteness — which schemas an app ships that a register does not hold.
 *
 * The descriptor inventory compared register versions only. An import that refused
 * one schema (an authorization action this OpenRegister did not know) went on with
 * the rest, stamped the register version, and the listing still said `current`.
 * This reads the schemas the instance's register holds and names the shipped ones
 * that are missing from it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;

/**
 * Compares the schema slugs a register is shipped with against the ones it holds.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
final class RegisterSchemaCompleteness {
	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog Reads the registers and their schemas.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterSchemaCatalogInterface $catalog,
	) {
	}//end __construct()

	/**
	 * The schema slugs a configuration document ships for each of its registers.
	 *
	 * A register lists its schemas by slug. A document that declares exactly one
	 * register also ships every schema it defines for it, so those slugs count too:
	 * a fragment may add a schema without touching the register's own list.
	 *
	 * @param array<string, mixed> $document A register configuration document.
	 *
	 * @return array<string, array<int, string>> Lowercased register slug to the schema slugs it ships.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function shippedSlugs(array $document): array {
		$registers = (array)($document['components']['registers'] ?? []);
		$defined   = [];
		if (count($registers) === 1) {
			$defined = $this->definedSlugs(document: $document);
		}

		$shipped = [];
		foreach ($registers as $key => $register) {
			$listed = array_merge($this->listedSlugs(register: $register), $defined);

			$shipped[strtolower($this->registerSlug(key: $key, register: $register))] = array_values(array_unique($listed));
		}

		return $shipped;
	}//end shippedSlugs()

	/**
	 * The slug of one declared register: its own `slug`, else its key.
	 *
	 * @param int|string $key      The register's key.
	 * @param mixed      $register The register declaration.
	 *
	 * @return string The slug.
	 */
	private function registerSlug(int|string $key, mixed $register): string {
		if (is_array($register) === true && isset($register['slug']) === true) {
			return (string)$register['slug'];
		}

		return (string)$key;
	}//end registerSlug()

	/**
	 * The schema slugs a register lists itself.
	 *
	 * @param mixed $register The register declaration.
	 *
	 * @return array<int, string> The slugs.
	 */
	private function listedSlugs(mixed $register): array {
		if (is_array($register) === false) {
			return [];
		}

		return array_values(
			array_filter(
				(array)($register['schemas'] ?? []),
				static fn (mixed $name): bool => is_string($name) === true && $name !== ''
			)
		);
	}//end listedSlugs()

	/**
	 * The slugs of the schemas a document defines under components.schemas.
	 *
	 * @param array<string, mixed> $document A register configuration document.
	 *
	 * @return array<int, string> The slugs.
	 */
	private function definedSlugs(array $document): array {
		$slugs = [];
		foreach ((array)($document['components']['schemas'] ?? []) as $key => $schema) {
			$slug = (string)$key;
			if (is_array($schema) === true && is_string($schema['slug'] ?? null) === true && $schema['slug'] !== '') {
				$slug = $schema['slug'];
			}

			$slugs[] = $slug;
		}

		return $slugs;
	}//end definedSlugs()

	/**
	 * The shipped schemas each register on the instance does not hold.
	 *
	 * A register that is not on the instance is not listed: it is absent, which the
	 * inventory already reports.
	 *
	 * @param array<string, array<int, string>> $shipped Lowercased register slug to the schema slugs it ships.
	 *
	 * @return array<string, array<int, string>> Lowercased register slug to its missing schema slugs; registers that miss none are left out.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function missing(array $shipped): array {
		$missing = [];
		foreach ($this->catalog->registers()->findAll(_multitenancy: false) as $register) {
			$slug = strtolower((string)$register->getSlug());
			if (isset($shipped[$slug]) === false || $shipped[$slug] === []) {
				continue;
			}

			$absent = $this->absentFrom(heldSlugs: $this->heldSlugs(schemaIds: $register->getSchemas()), shipped: $shipped[$slug]);
			if ($absent !== []) {
				$missing[$slug] = $absent;
			}
		}

		return $missing;
	}//end missing()

	/**
	 * The lowercased slugs of the schemas with the given ids.
	 *
	 * @param array<int|string, mixed> $schemaIds The register's schema ids.
	 *
	 * @return array<int, string> The slugs.
	 */
	private function heldSlugs(array $schemaIds): array {
		$ids = array_values(array_filter($schemaIds, 'is_scalar'));
		if ($ids === []) {
			return [];
		}

		$held = [];
		foreach ($this->catalog->schemas()->findMultiple(ids: $ids, _rbac: false, _multitenancy: false) as $schema) {
			$held[] = strtolower((string)$schema->getSlug());
		}

		return $held;
	}//end heldSlugs()

	/**
	 * The shipped slugs a register does not hold.
	 *
	 * @param array<int, string> $heldSlugs Lowercased slugs the register holds.
	 * @param array<int, string> $shipped   Slugs the app ships for it.
	 *
	 * @return array<int, string> The missing slugs, in shipped order.
	 */
	private function absentFrom(array $heldSlugs, array $shipped): array {
		return array_values(array_filter($shipped, static fn (string $slug): bool => in_array(strtolower($slug), $heldSlugs, true) === false));
	}//end absentFrom()
}//end class
