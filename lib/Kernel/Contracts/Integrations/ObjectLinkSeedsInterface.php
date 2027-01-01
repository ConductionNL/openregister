<?php
/**
 * ObjectLinkSeedsInterface: writes, checks and removes the links an example set puts on its objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The email, Deck, Talk and calendar links of objects, as fields in and keys out.
 *
 * Integrations owns the link tables; the example sets (Configuration) seed and revert
 * their links through this port without naming the link entities or their mappers.
 *
 * A link key is either the link's row id (what seed() returns), or for `deck`, `talk` and
 * `calendar` the pair `<object uuid>/<card id|room token|event uid>`, which names every link
 * of that object to that card, room or event.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
interface ObjectLinkSeedsInterface {

	/**
	 * The kinds of link this port writes.
	 *
	 * @var string[]
	 */
	public const KINDS = ['email', 'deck', 'talk', 'calendar'];

	/**
	 * Store a link from its fields (the link entity's property names); a `talk` link that already
	 * joins the object and the room is reused.
	 *
	 * @param string               $kind   One of KINDS.
	 * @param array<string, mixed> $fields The link's fields, e.g. objectUuid, registerId, schemaId, linkedBy, linkedAt.
	 *
	 * @return string The link's row id.
	 *
	 * @throws \InvalidArgumentException When the kind is not one of KINDS.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function seed(string $kind, array $fields): string;

	/**
	 * Whether a link is still there.
	 *
	 * @param string $kind   One of KINDS.
	 * @param string $linkId The link key (a row id for `email` and `deck`, the pair for `talk`).
	 *
	 * @return bool False when it is gone or cannot be read.
	 *
	 * @throws \InvalidArgumentException When the kind cannot be checked this way (`calendar`).
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function isSeeded(string $kind, string $linkId): bool;

	/**
	 * Remove a link.
	 *
	 * @param string $kind   One of KINDS.
	 * @param string $linkId The link key: a row id, or the pair.
	 *
	 * @return bool True when a link was removed, false when there was none.
	 *
	 * @throws \InvalidArgumentException When the kind is not one of KINDS.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function unseed(string $kind, string $linkId): bool;
}//end interface
