<?php

/**
 * NcEntitySemanticMap — the canonical mapping of Nextcloud entity kinds onto the
 * virtual OpenRegister schema that projects them.
 *
 * Each row ties a Nextcloud entity type (user, group, …) to (a) the virtual
 * `register`/`schema` slugs it is seeded under, (b) the schema.org CURIE that
 * becomes the schema's `x-schema-org` marker (feeding the single
 * {@see \OCA\OpenRegister\Service\JsonLd\JsonLdContextService::getImplementedTypes()}
 * → {@see \OCA\OpenRegister\Service\SemanticTypeResolver} path — no parallel
 * resolution branch), (c) the id of the read-only ObjectSourceProvider that
 * serves its objects live, and (d) the Nextcloud app that must be installed for
 * the provider to be usable (`null` = Nextcloud core, always available).
 *
 * The seed step (see {@see \OCA\OpenRegister\Repair\SeedDirectoryVirtualSchemas})
 * materialises one virtual register + schema per row. This first slice ships the
 * two always-available core rows (user → Person, group → Organization); the
 * commented follow-on rows are the planned next providers, each a separate change
 * that reuses the Integration Registry read code (see tasks.md §5.1).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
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
 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

/**
 * Static registry of Nextcloud-entity → virtual-schema semantic mappings.
 */
final class NcEntitySemanticMap {

	/**
	 * The virtual register slug every core NC-entity schema is seeded under.
	 *
	 * @var string
	 */
	public const DIRECTORY_REGISTER = 'directory';

	/**
	 * Canonical NC-entity → virtual-schema rows.
	 *
	 * Row shape:
	 *  - `register`    — virtual register slug (core rows live in `directory`; each
	 *                    app-gated row lives in its own app-named register so the
	 *                    ADR-048 app-enabled gate degrades it when the app is gone);
	 *  - `schema`      — virtual schema slug (always `nc-`-prefixed so it never
	 *                    collides with a leaf-app schema of the same bare name);
	 *  - `schemaOrg`   — schema.org CURIE → the schema's `x-schema-org` marker;
	 *  - `provider`    — the ObjectSourceProvider id that serves its objects;
	 *  - `requiredApp` — the NC app that must be installed for the provider to be
	 *                    usable (`null` = Nextcloud core, always available);
	 *  - `application` — the register's `application` (drives the ADR-048 gate);
	 *  - `writable`    — OPTIONAL, absent means read-only. Sets the schema's
	 *                    `x-openregister-object-source.readOnly`, which is the
	 *                    annotation the save/delete dispatch reads before it will
	 *                    delegate a write. Only `nc-organisation` carries it.
	 *
	 * Notes on the rows:
	 *  - `organisation` is OpenRegister's own organisation, projected so a leaf schema
	 *    can point a `{"$ref": ...}` at it. Several apps declared their own
	 *    `organization` SCHEMA precisely because there was nothing here to reference,
	 *    and a schema slug is global per organisation, so those copies collide. It is
	 *    `nc-`-prefixed for the reason the app-gated rows are: it must not collide with
	 *    the leaf-app `organization` schemas it exists to replace, which have to keep
	 *    working until each app has migrated off them. It is WRITABLE, and the only row
	 *    that is. A read-only projection cannot replace the leaf copies, because the
	 *    apps that declared them CREATE organisations: stackiq's setup walkthrough says
	 *    "Click New and save an organisation" and advances on `object-created`. The
	 *    write goes through `OrganisationService::createOrganisation()`, so the slug,
	 *    the owner and the admin-group RBAC grant are assigned as they are anywhere
	 *    else, and `remove()` refuses outright. The other rows project someone else's
	 *    system (a Nextcloud user, a Deck card) and stay read-only.
	 *  - The app-gated rows (contact onwards) each live on their OWN app-named register
	 *    whose `application` names the backing app, so the ADR-048 app-enabled gate degrades the
	 *    projection when the backing app is uninstalled. Their schemas are
	 *    `nc-`-prefixed to avoid colliding with same-named leaf-app schemas (e.g.
	 *    `contact`, `event`).
	 *  - `task` reuses the EXISTING `caldav-vtodo` provider (no new provider class):
	 *    VTODOs are served from the core `dav` app, so the register's `application`
	 *    gates on the optional `tasks` UI app.
	 *  - `note` is the acting user's own notes on OpenRegister objects (Nextcloud
	 *    comments with objectType "openregister"), so a dashboard can show "my notes"
	 *    back. Gated on the shipped `comments` app.
	 *  - `tables`: Nextcloud Tables hosts MANY tables (unlike the one-entity-kind
	 *    rows), so this row records only the provider and app gate; the concrete
	 *    per-table schemas are auto-seeded under the `tables` register by
	 *    SeedTablesVirtualSchemas / `occ openregister:tables:sync` (design D7). Its
	 *    `schema` slug is a nominal placeholder: no single schema is seeded from it.
	 *
	 * The rows live in nc-entity-semantic-map.json beside this class; `register`
	 * there is the literal `directory` (DIRECTORY_REGISTER) for the core rows.
	 */
	private const FILE = __DIR__ . '/nc-entity-semantic-map.json';

	/**
	 * The rows, read once per process.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $entities = null;

	/**
	 * Canonical NC-entity → virtual-schema rows, keyed by entity (shape above).
	 *
	 * @return array<string, array{register: string, schema: string, schemaOrg: string,
	 *     provider: string, requiredApp: string|null, application: string,
	 *     writable?: bool}> The rows.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public static function entities(): array {
		if (self::$entities === null) {
			self::$entities = json_decode((string) file_get_contents(self::FILE), true, 4, JSON_THROW_ON_ERROR);
		}

		return self::$entities;
	}//end entities()

	/**
	 * Not instantiable — this is a static map only.
	 */
	private function __construct() {
	}//end __construct()
}//end class
