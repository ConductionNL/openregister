<?php

/**
 * Core port: the OpenRegister organisations an example set finds, creates and removes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * What the example-set install and remove ask of Core about organisations, so they
 * never name the organisation entity or its mapper.
 *
 * Implemented by Service/ExampleSet/ExampleSetInstance.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
interface ExampleOrganisationsInterface {

	/**
	 * The organisation is gone, also when it already was.
	 */
	public const DELETED = 'deleted';

	/**
	 * The organisation was kept: it has other members.
	 */
	public const LEFT = 'left';

	/**
	 * The organisation was kept: a live object belongs to it.
	 */
	public const IN_USE = 'in use';

	/**
	 * The organisation could not be read or removed.
	 */
	public const FAILED = 'failed';

	/**
	 * The instance values a set may refer to, such as the base url.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function values(): array;

	/**
	 * The uuid of every organisation on the instance, by slug and by name.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-finds-openregister-organisations-and-creates-the-ones-its-cast-needs-req-exs-016
	 */
	public function uuids(): array;

	/**
	 * Find the declared organisation, or create it.
	 *
	 * @param array<string, mixed> $declared The organisation as the set declares it.
	 * @param array<int, string>   $made     The uuids of the organisations this set made.
	 * @param bool                 $active   Whether a new organisation becomes its members' active one.
	 *
	 * @return array{uuid: string, created: bool, error: string}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-finds-openregister-organisations-and-creates-the-ones-its-cast-needs-req-exs-016
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-organisation-the-set-made-gains-the-quota-it-declares-later
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
	 */
	public function ensure(array $declared, array $made, bool $active): array;

	/**
	 * Remove an organisation the set made, unless it is still used.
	 *
	 * @param string                        $uuid      The organisation's uuid.
	 * @param (callable(string): bool)|null $ignorable Whether a member does not keep the organisation.
	 *
	 * @return string One of the four outcome constants.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function delete(string $uuid, ?callable $ignorable = null): string;
}//end interface
