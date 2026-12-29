<?php

/**
 * FlowIdentity: the uuid a new flow may ask for, and the slug every flow carries.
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
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * What identifies a flow across instances.
 *
 * A uuid is global: a create may name one so an exported flow keeps its uuid,
 * but only while no flow on this instance holds it. A slug is unique per app
 * within one organisation, so the same exported flow can live in two
 * organisations of one instance under the same slug and different uuids.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
class FlowIdentity {

	/**
	 * The longest slug the column holds.
	 */
	public const SLUG_MAX_LENGTH = 128;

	/**
	 * The most numbered variants tried before a derived slug gives up.
	 */
	private const MAX_SUFFIX = 1000;

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $mapper Reads flows by uuid and by slug.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * A slug from any text: lowercase letters, digits and single dashes.
	 *
	 * @param string $text The text, such as a name or a requested slug.
	 *
	 * @return string The slug; empty when the text holds no letter or digit.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-has-a-slug-unique-per-app
	 */
	public static function slugify(string $text): string {
		$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');

		return rtrim(substr($slug, 0, self::SLUG_MAX_LENGTH), '-');
	}//end slugify()

	/**
	 * Whether a text is a uuid (any version, hyphenated).
	 *
	 * @param string $text The text.
	 *
	 * @return bool
	 */
	public static function isUuid(string $text): bool {
		return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $text) === 1;
	}//end isUuid()

	/**
	 * The uuid a new flow asks for, or null when it asks for none.
	 *
	 * @param array<string, mixed> $data The create payload.
	 *
	 * @return string|null The requested uuid, lowercased.
	 *
	 * @throws InvalidArgumentException When the uuid is malformed or already held by a flow.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-create-may-name-the-flow-s-uuid
	 */
	public function requestedUuid(array $data): ?string {
		$uuid = strtolower(trim((string)($data['uuid'] ?? '')));
		if ($uuid === '') {
			return null;
		}

		if (self::isUuid(text: $uuid) === false) {
			throw new InvalidArgumentException('uuid must be a uuid such as 0f8fad5b-d9cb-469f-a165-70867728950e.');
		}

		if ($this->uuidTaken(uuid: $uuid) === true) {
			throw new InvalidArgumentException('A flow with uuid ' . $uuid . ' already exists on this instance.');
		}

		return $uuid;
	}//end requestedUuid()

	/**
	 * Whether any flow on this instance, in any organisation, holds the uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-create-may-name-the-flow-s-uuid
	 */
	public function uuidTaken(string $uuid): bool {
		try {
			$this->mapper->findByUuid($uuid);
		} catch (DoesNotExistException) {
			return false;
		}

		return true;
	}//end uuidTaken()

	/**
	 * Give the flow its slug before it is written.
	 *
	 * A slug the caller sent is normalised and must be free within the flow's
	 * organisation and app. Without one, a flow that has none yet gets one from
	 * its name, numbered when that is taken; a flow that has one keeps it.
	 *
	 * @param Flow $flow      The flow with the edit applied.
	 * @param bool $requested Whether the caller sent a slug.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a requested slug is empty after normalising, or taken.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-has-a-slug-unique-per-app
	 */
	public function settleSlug(Flow $flow, bool $requested): void {
		if ($requested === true) {
			$flow->setSlug($this->requestedSlug(flow: $flow));
			return;
		}

		$current = self::slugify(text: (string)$flow->getSlug());
		if ($current !== '') {
			$flow->setSlug($current);
			return;
		}

		$flow->setSlug($this->freeSlug(flow: $flow, base: self::slugify(text: (string)$flow->getName())));
	}//end settleSlug()

	/**
	 * The slug the caller asked for, normalised, once it is usable and free.
	 *
	 * @param Flow $flow The flow carrying the requested slug.
	 *
	 * @return string The slug.
	 *
	 * @throws InvalidArgumentException When it is empty after normalising or another flow holds it.
	 */
	private function requestedSlug(Flow $flow): string {
		$slug = self::slugify(text: (string)$flow->getSlug());
		if ($slug === '') {
			throw new InvalidArgumentException('slug must contain at least one letter or digit.');
		}

		if ($this->slugHeldByAnother(flow: $flow, slug: $slug) === true) {
			throw new InvalidArgumentException(
				'Another flow of app "' . (string)$flow->getApp() . '" in this organisation already has slug "' . $slug . '".'
			);
		}

		return $slug;
	}//end requestedSlug()

	/**
	 * The base slug, or the first numbered variant of it that is free.
	 *
	 * @param Flow   $flow The flow the slug is for.
	 * @param string $base The slug derived from the name; empty falls back to `flow`.
	 *
	 * @return string The free slug.
	 *
	 * @throws InvalidArgumentException When no free variant is found.
	 */
	private function freeSlug(Flow $flow, string $base): string {
		if ($base === '') {
			$base = 'flow';
		}

		$candidate = $base;
		for ($suffix = 2; $suffix <= self::MAX_SUFFIX; $suffix++) {
			if ($this->slugHeldByAnother(flow: $flow, slug: $candidate) === false) {
				return $candidate;
			}

			$tail = '-' . $suffix;
			$candidate = rtrim(substr($base, 0, (self::SLUG_MAX_LENGTH - strlen($tail))), '-') . $tail;
		}

		throw new InvalidArgumentException('No free slug could be derived from "' . $base . '"; send one.');
	}//end freeSlug()

	/**
	 * Whether a flow other than this one, in its organisation and app, holds the slug.
	 *
	 * Read without a viewer: a slug another user's flow holds is taken too.
	 *
	 * @param Flow   $flow The flow being saved.
	 * @param string $slug The slug.
	 *
	 * @return bool
	 */
	private function slugHeldByAnother(Flow $flow, string $slug): bool {
		foreach ($this->slugHolders(flow: $flow, slug: $slug) as $holder) {
			if ($holder->getUuid() !== $flow->getUuid()) {
				return true;
			}
		}

		return false;
	}//end slugHeldByAnother()

	/**
	 * At most two flows of the flow's app and organisation that hold a slug.
	 *
	 * @param Flow   $flow The flow whose app and organisation scope the slug.
	 * @param string $slug The slug.
	 *
	 * @return array<int, Flow> The holders.
	 */
	private function slugHolders(Flow $flow, string $slug): array {
		return $this->mapper->findAllFlows(
			selection: new FlowSelection(
				app: (string)$flow->getApp(),
				organisation: (string)$flow->getOrganisation(),
				slug: $slug
			),
			query: new ListQuery(limit: 2, offset: 0)
		);
	}//end slugHolders()

	/**
	 * The flow of an organisation and app with this slug, or null.
	 *
	 * The selection's slug is normalised first; its app and organisation scope the lookup.
	 *
	 * @param FlowSelection $selection The organisation uuid, the owning app id and the slug.
	 *
	 * @return Flow|null
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-import-matches-a-flow-by-uuid-then-by-app-and-slug
	 */
	public function findBySlug(FlowSelection $selection): ?Flow {
		$found = $this->mapper->findAllFlows(
			selection: new FlowSelection(
				app: $selection->app,
				organisation: $selection->organisation,
				slug: self::slugify(text: (string)$selection->slug)
			),
			query: new ListQuery(limit: 1, offset: 0)
		);

		return ($found[0] ?? null);
	}//end findBySlug()
}//end class
