<?php

/**
 * StateFieldRuleResolverInterface: what callers outside the component use of StateFieldRuleResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\Schema;

/**
 * Resolve the field rules a lifecycle state declares for an object.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 */
interface StateFieldRuleResolverInterface {

	/**
	 * The lifecycle annotation of a schema, or null when it declares none.
	 *
	 * @param Schema $schema The schema to read.
	 *
	 * @return array<string, mixed>|null The annotation.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function annotationOf(Schema $schema): ?array;

	/**
	 * The state an object is in, read off its own data.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return string|null The state, or null when the object carries no value.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function stateOf(array $annotation, array $data): ?string;

	/**
	 * The rules that apply, read straight from an annotation, in the state the data names.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param array<string, mixed> $data       The object's data, whose own state is the one resolved.
	 *
	 * @return StateFieldRules The three lists, already decided.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function resolveFromAnnotation(array $annotation, array $data): StateFieldRules;

	/**
	 * The rules that apply in a given state, read straight from an annotation.
	 *
	 * @param array<string, mixed> $annotation The lifecycle annotation.
	 * @param ObjectInState        $object     The object's data and the state to resolve for.
	 *
	 * @return StateFieldRules The three lists, already decided.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function resolveInState(array $annotation, ObjectInState $object): StateFieldRules;
}//end interface
