<?php

/**
 * RelationTypeResolverInterface: what callers outside the component use of RelationTypeResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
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

namespace OCA\OpenRegister\Service\Relation;

use OCA\OpenRegister\Db\Schema;

/**
 * Declares what callers use of RelationTypeResolver: the direction constants, the
 * descriptors and the rows; the rest of the class stays its own.
 */
interface RelationTypeResolverInterface {

	/**
	 * The row travels from the object being read towards the object it names.
	 *
	 * @var string
	 */
	public const DIRECTION_OUTGOING = 'outgoing';

	/**
	 * The row travels from another object towards the object being read.
	 *
	 * @var string
	 */
	public const DIRECTION_INCOMING = 'incoming';

	/**
	 * What the far side reads when the referencing property declares nothing.
	 *
	 * @var string
	 */
	public const FALLBACK_INVERSE_LABEL = 'referenced by';

	/**
	 * Every relation descriptor a schema declares, keyed by property name.
	 *
	 * Every `$ref` property gets a descriptor, annotated or not, because a
	 * caller that has to ask "is there one" per row is a caller that will
	 * forget to. An unannotated property resolves to its own title and the
	 * generic fallback, which is exactly what the spec says it reads as.
	 *
	 * @param Schema|null $schema The schema owning the properties.
	 * @param string $language The BCP-47 tag to resolve labels in.
	 *
	 * @return array<string, array<string, mixed>> Descriptors, keyed by property name.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function descriptors(?Schema $schema, string $language = 'nl'): array;

	/**
	 * The descriptor of one property, or of the first segment of a dot path.
	 *
	 * @param Schema|null $schema   The schema owning the property.
	 * @param string      $property The property name, or a dot path whose first segment is the property name.
	 * @param string      $language The BCP-47 tag to resolve labels in.
	 *
	 * @return array<string, mixed>|null The descriptor.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function descriptorFor(?Schema $schema, string $property, string $language = 'nl'): ?array;

	/**
	 * A descriptor turned into the row a client renders, for one direction.
	 *
	 * @param array<string, mixed>|null $descriptor The resolved descriptor.
	 * @param string                    $direction  One of the DIRECTION_* constants.
	 * @param string|null               $path       The stored relation path, when known.
	 *
	 * @return array<string, mixed> The relation row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function row(?array $descriptor, string $direction, ?string $path = null): array;
}//end interface
