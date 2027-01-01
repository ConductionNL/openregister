<?php

/**
 * OpenRegister CategoryChange
 *
 * Whether one update of a record changes the selectielijst category it names
 * through its override property, and whether that change is still allowed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Service\RecordUpdate;

/**
 * The category-change checks of an update; stateless.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class CategoryChange {
		/**
	 * The property a record names its own category through, when its schema archives and declares one.
	 *
	 * @param RecordUpdate $update The record before and after.
	 *
	 * @return string|null Null when the schema does not archive or declares no such property.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function property(RecordUpdate $update): ?string {
		$archive  = $update->schema->getArchive();
		$property = (new ClassificationOverride())->propertyOf(archive: $archive, configuration: ($update->schema->getConfiguration() ?? []));
		if (($archive['enabled'] ?? false) !== true) {
			return null;
		}

		return $property;
	}//end property()

		/**
	 * Whether an update leaves the category the record requests through its override property as it was.
	 *
	 * @param RecordUpdate $update   The record before and after.
	 * @param string       $property The override property.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function unchanged(RecordUpdate $update, string $property): bool {
		$override = new ClassificationOverride();
		$requested = $override->requested(property: $property, data: $update->object->getObject());

		return $requested === $override->requested(property: $property, data: $update->previousData);
	}//end unchanged()

		/**
	 * Refuse a category change on a record already nominated at its terminal state.
	 *
	 * @param array       $retention The record's retention block
	 * @param string|null $effective The record's new effective category
	 *
	 * @return void
	 *
	 * @throws ObjectStateWriteException When the record is not live or already carries a nomination
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function assertMayChange(array $retention, ?string $effective): void {
		$live = in_array(($retention['archiefstatus'] ?? RecordState::ACTIVE), RecordState::ACTIVE_ALIASES, true);
		if ($live === false || isset($retention['nomination']) === true) {
			throw new ObjectStateWriteException(
				message: 'Cannot change the selectielijst category to "' . (string)$effective
					. '": this record was already nominated under "' . (string)($retention['classification'] ?? '')
					. '". Recompute its nomination instead.'
			);
		}
	}//end assertMayChange()
}//end class
