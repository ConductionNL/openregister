<?php

/**
 * FlowImportMatcher: which of the caller's flows an imported flow is.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowColumns;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Matches an imported flow by uuid, then by app and slug, in the caller's organisation.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowIdentity::slugify() and isUuid() are pure functions.
 *
 * @spec openspec/specs/flow-portability/spec.md#requirement-an-import-matches-a-flow-by-uuid-then-by-app-and-slug
 */
class FlowImportMatcher {

	/**
	 * Constructor.
	 *
	 * @param FlowServiceInterface $flows    Finds a flow the caller can see, and the caller's organisation.
	 * @param FlowIdentity $identity Finds a flow by slug, and tells whether a uuid is taken.
	 */
	public function __construct(
		private readonly FlowServiceInterface $flows,
		private readonly FlowIdentity $identity,
	) {
	}//end __construct()

	/**
	 * The caller's flow this entry is, by uuid first and then by app and slug, with how it was found.
	 *
	 * A uuid that names a flow the caller cannot see is not a match: the
	 * entry is then matched by slug, or created under a new uuid.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 * @param string               $slug  The entry's slug.
	 * @param string               $app   The entry's app.
	 *
	 * @return array{0: Flow|null, 1: string}
	 *
	 * @throws InvalidArgumentException When the slug belongs to a flow of the organisation the caller cannot edit.
	 */
	public function match(array $entry, string $slug, string $app): array {
		$uuid = trim((string)($entry['uuid'] ?? ''));
		if ($uuid !== '') {
			$flow = $this->visible(uuid: $uuid);
			if ($flow !== null) {
				return [$flow, 'uuid'];
			}
		}

		return $this->matchBySlug(slug: $slug, app: $app);
	}//end match()

	/**
	 * The flow of the active organisation that holds a slug for an app.
	 *
	 * @param string $slug The slug the entry carries, or ''.
	 * @param string $app  The app the slug is scoped to.
	 *
	 * @return array{0: Flow|null, 1: string} The flow and 'slug', or [null, ''] when no flow holds it.
	 *
	 * @throws InvalidArgumentException When the slug is held by a flow the caller cannot see.
	 */
	private function matchBySlug(string $slug, string $app): array {
		$holder = $this->slugHolder(slug: $slug, app: $app);
		if ($holder === null) {
			return [null, ''];
		}

		$flow = $this->visible(uuid: (string)$holder->getUuid());
		if ($flow === null) {
			throw new InvalidArgumentException('Flow slug "' . $slug . '" is held by a flow in this organisation that you cannot see.');
		}

		return [$flow, 'slug'];
	}//end matchBySlug()

	/**
	 * The flow of the active organisation that holds a slug for an app, read without a visibility check.
	 *
	 * @param string $slug The slug the entry carries, or ''.
	 * @param string $app  The app the slug is scoped to.
	 *
	 * @return Flow|null The holder, or null when there is no active organisation, no slug or no holder.
	 */
	private function slugHolder(string $slug, string $app): ?Flow {
		$organisation = $this->flows->activeOrganisation();
		if ($organisation === null || $slug === '') {
			return null;
		}

		return $this->identity->findBySlug(
			selection: new FlowSelection(columns: new FlowColumns(app: $app, organisation: $organisation, slug: $slug))
		);
	}//end slugHolder()

	/**
	 * The caller's flow with this uuid, or null when it does not exist or is not theirs.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Flow|null
	 */
	private function visible(string $uuid): ?Flow {
		try {
			return $this->flows->find(uuid: $uuid);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end visible()

	/**
	 * The uuid a new flow keeps: the exported one when it is free on this instance, otherwise null (a new one).
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return string|null
	 */
	public function creatableUuid(array $entry): ?string {
		$uuid = strtolower(trim((string)($entry['uuid'] ?? '')));
		if (FlowIdentity::isUuid(text: $uuid) === false) {
			return null;
		}

		if ($this->identity->uuidTaken(uuid: $uuid) === true) {
			return null;
		}

		return $uuid;
	}//end creatableUuid()

	/**
	 * The entry's app, defaulting the way a create does.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return string
	 */
	public function appOf(array $entry): string {
		$app = trim((string)($entry['app'] ?? ''));
		if ($app === '') {
			return 'openregister';
		}

		return $app;
	}//end appOf()

	/**
	 * The entry's slug, or one derived from its name.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return string
	 */
	public function slugOf(array $entry): string {
		$slug = FlowIdentity::slugify(text: (string)($entry['slug'] ?? ''));
		if ($slug !== '') {
			return $slug;
		}

		return FlowIdentity::slugify(text: (string)($entry['name'] ?? ''));
	}//end slugOf()
}//end class
