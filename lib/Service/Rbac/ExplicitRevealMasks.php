<?php

/**
 * ExplicitRevealMasks: the explicit-reveal reads and masks callers outside lib/Service call statically.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;

/**
 * Each method hands its arguments, unchanged, to the ExplicitReveal method of
 * the same name and returns its answer, so callers outside lib/Service name
 * this class rather than ExplicitReveal. Types only: no rule lives here.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Delegates to ExplicitReveal's static reads.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class ExplicitRevealMasks implements ExplicitRevealMaskerInterface {

	/**
	 * Whether a property definition makes the property explicit-reveal.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isExplicit(mixed $definition): bool {
		return ExplicitRevealRules::isExplicit(definition: $definition);
	}//end isExplicit()

	/**
	 * The explicit-reveal properties of a schema.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function explicitProperties(?Schema $schema): array {
		return ExplicitRevealRules::explicitProperties(schema: $schema);
	}//end explicitProperties()

	/**
	 * Mask every explicit-reveal value of an object, with no grant.
	 *
	 * @param Schema|null          $schema The object's schema.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The object, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function maskAll(?Schema $schema, array $object): array {
		return ExplicitRevealRules::maskAll(schema: $schema, object: $object);
	}//end maskAll()

	/**
	 * Mask every explicit-reveal value of an object, with no grant (the contract's instance form of maskAll()).
	 *
	 * @param SchemaInterface|null $schema The object's schema.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The object, masked.
	 *
	 * @throws InvalidArgumentException When the schema is not a stored schema.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function masked(?SchemaInterface $schema, array $object): array {
		if ($schema !== null && $schema instanceof Schema === false) {
			throw new InvalidArgumentException('Only a stored schema can be masked.');
		}

		return ExplicitRevealRules::maskAll(schema: $schema, object: $object);
	}//end masked()
}//end class
