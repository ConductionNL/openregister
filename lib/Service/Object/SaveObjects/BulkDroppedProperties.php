<?php

/**
 * The undeclared properties a bulk save drops, per object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObjects;

use OCA\OpenRegister\Db\MagicMapper\MagicDroppedProperties;
use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * Collects, per object uuid, the properties its schema does not declare.
 *
 * The bulk write keeps only the table's columns, so these are not stored. The
 * drop itself does not change; it is logged as a warning (once per schema and
 * property) and listed in the bulk result under `droppedProperties`.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) MagicDroppedProperties::undeclaredIn() is a pure function.
 *
 * @spec openspec/changes/portable-flows/specs/object-save-semantics/spec.md#requirement-a-save-says-which-undeclared-properties-it-dropped
 */
final class BulkDroppedProperties {

	/**
	 * The dropped property names, by object uuid.
	 *
	 * @var array<string, list<string>>
	 */
	private array $byUuid = [];

	/**
	 * Logs the warning, once per schema and property.
	 *
	 * @var MagicDroppedProperties
	 */
	private readonly MagicDroppedProperties $reporter;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Receives the warning.
	 */
	public function __construct(LoggerInterface $logger) {
		$this->reporter = new MagicDroppedProperties(logger: $logger);
	}//end __construct()

	/**
	 * Note what one object's data holds that its schema does not declare.
	 *
	 * @param string $uuid   The object uuid.
	 * @param array  $data   The object's business data.
	 * @param mixed  $schema The object's schema; anything but a Schema records nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portable-flows/specs/object-save-semantics/spec.md#requirement-a-save-says-which-undeclared-properties-it-dropped
	 */
	public function record(string $uuid, array $data, mixed $schema): void {
		// A schema that declares nothing is left alone, as MagicDroppedProperties::forgetOn() does:
		// an empty list more often means properties that were not loaded than a schema that stores nothing.
		if ($schema instanceof Schema === false || $uuid === '' || $schema->getProperties() === []) {
			return;
		}

		$dropped = MagicDroppedProperties::undeclaredIn(data: $data, declared: $schema->getProperties());
		if ($dropped === []) {
			return;
		}

		$this->byUuid[$uuid] = $dropped;
		$this->reporter->report(data: $data, schema: $schema);
	}//end record()

	/**
	 * The dropped property names by object uuid; empty when nothing was dropped.
	 *
	 * @return array<string, list<string>>
	 *
	 * @spec openspec/changes/portable-flows/specs/object-save-semantics/spec.md#requirement-a-save-says-which-undeclared-properties-it-dropped
	 */
	public function all(): array {
		return $this->byUuid;
	}//end all()
}//end class
