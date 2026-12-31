<?php

/**
 * StateFieldRulesInterface: the resolved state-field rules as their readers outside the resolver see them.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use JsonSerializable;

/**
 * The hidden, read-only and required fields of one lifecycle state, typed for
 * the listener that refuses writes against them and for the property access
 * handler that strips and publishes them. It serialises to the published
 * `@self.fieldRules` shape.
 *
 * A value, not a service: the resolver returns it and nothing is bound.
 */
interface StateFieldRulesInterface extends JsonSerializable {

	/**
	 * The state these rules belong to.
	 *
	 * @return string|null The state, or null when the schema declares no lifecycle.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function getState(): ?string;

	/**
	 * Whether any rule at all applies.
	 *
	 * @return bool True when the hidden, read-only and required lists are all empty.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function isEmpty(): bool;

	/**
	 * Properties kept out of the rendered object.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function getHidden(): array;

	/**
	 * Properties rendered but refused on change.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function getReadOnly(): array;

	/**
	 * Properties that may not be left empty.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function getRequired(): array;

	/**
	 * The refusal sentence the author declared for a property, when there is one.
	 *
	 * @param string $property The property name.
	 *
	 * @return string|null The declared message, or null.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function messageFor(string $property): ?string;
}//end interface
