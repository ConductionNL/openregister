<?php

/**
 * OpenRegister Retention Defaults
 *
 * The retention block a record gets when it has no nomination yet.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\RetentionRules;

/**
 * The schema's (or the selection list's) archival defaults for a record without a nomination.
 *
 * Moved out of RetentionService, which still answers applyArchivalMetadata() and
 * asks this class for the block it writes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
 */
final class RetentionDefaults {

	/**
	 * Constructor.
	 *
	 * @param RetentionRules $rules The archival settings, the selectielijst resolver and the action date calculator.
	 */
	public function __construct(
		private readonly RetentionRules $rules,
	) {
	}//end __construct()

	/**
	 * The retention block of a record that has no nomination yet: the schema's (or the
	 * selection list's) defaults, and the action date when a bewaartermijn applies.
	 *
	 * @param ObjectEntity $object The record, archiving enabled on its schema.
	 * @param Schema       $schema The record's schema.
	 *
	 * @return array<string, mixed> The retention block.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-calculate-archiefactiedatum-using-configurable-afleidingswijzen
	 */
	public function retentionFor(ObjectEntity $object, Schema $schema): array {
		$archiveConfig = $schema->getArchive();

		$applied = $this->resolveArchivalDefaults(
			archiveConfig: $archiveConfig,
			classification: $this->effectiveCategory(object: $object, archiveConfig: $archiveConfig)
		);

		$retention = $this->withArchivalDefaults(retention: ($object->getRetention() ?? []), applied: $applied);

		// Calculate archiefactiedatum if bewaartermijn is set.
		if ($applied['bewaartermijn'] !== null) {
			$retention['archiefactiedatum'] = $this->rules->actionDateCalculator->calculate(
				object: $object,
				schema: $schema,
				retentionPeriod: $applied['bewaartermijn']
			);
		}

		return $retention;
	}//end retentionFor()

	/**
	 * The extension the archival settings give an action date when the caller names none.
	 *
	 * @return mixed The ISO 8601 duration, P1Y when the settings give none.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function defaultExtensionPeriod(): mixed {
		$settings = $this->rules->settingsHandler->getArchivalSettingsOnly();

		return $settings['defaultExtensionPeriod'] ?? 'P1Y';
	}//end defaultExtensionPeriod()

	/**
	 * The schema's category, unless an archivist assigned this record its own
	 * (openregister#2030) or it names its own through the property the schema
	 * declares for that (DECISIONS row 48).
	 *
	 * @param ObjectEntity $object        The record.
	 * @param array        $archiveConfig The schema's archive block.
	 *
	 * @return string|null
	 */
	private function effectiveCategory(ObjectEntity $object, array $archiveConfig): ?string {
		return (new ClassificationOverride())->effectiveForRecord(
			declaration: new CategoryDeclaration(archive: $archiveConfig),
			data: $object->getObject(),
			retention: $object->getRetention()
		);
	}//end effectiveCategory()

	/**
	 * Write the decided nominatie, period, source and provenance into a retention block.
	 *
	 * @param array $retention The record's retention block
	 * @param array $applied   The decision from resolveArchivalDefaults(), naming the effective category
	 *
	 * @return array The retention block with the archival metadata set
	 */
	private function withArchivalDefaults(array $retention, array $applied): array {
		// Build archival metadata.
		$retention['archiefnominatie'] = $applied['archiefnominatie'];
		$retention['archiefstatus'] = RecordState::ACTIVE;
		$retention['classification'] = $applied['classification'];
		$retention['bewaartermijn'] = $applied['bewaartermijn'];
		$retention['selectielijstBron'] = $applied['selectielijstBron'];

		// GAP B1. WHICH list is not WHICH VERSION OF THAT LIST. The same
		// category carries different retention periods across revisions, so a
		// decision recorded with only the list's name cannot be justified once
		// the list moves. These are English keys beside a Dutch one on purpose:
		// `selectielijstBron` predates the vocabulary decision and existing
		// consumers read it, while everything new speaks the abstract layer's
		// language.
		foreach ($applied['provenance'] as $key => $value) {
			$retention[$key] = $value;
		}

		return $retention;
	}//end withArchivalDefaults()

	/**
	 * Decide the nominatie, the retention period and where they came from.
	 *
	 * Three sources in precedence order: the selectielijst entry the schema's
	 * classification points at, then the schema's own defaults, then the
	 * schema's explicit `bewaartermijnOverride`, which wins over both because
	 * it is a deliberate local decision rather than a fallback.
	 *
	 * @param array       $archiveConfig  The schema's archive block
	 * @param string|null $classification The record's effective category
	 *
	 * @return array{archiefnominatie: string, bewaartermijn: string|null, selectielijstBron: string|null, provenance: array<string, string>,
	 *                                 classification: string|null}
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	private function resolveArchivalDefaults(array $archiveConfig, ?string $classification): array {
		$applied = [
			'archiefnominatie' => ($archiveConfig['defaultNominatie'] ?? 'nog_niet_bepaald'),
			'bewaartermijn' => ($archiveConfig['defaultBewaartermijn'] ?? null),
			'selectielijstBron' => null,
			'provenance' => [],
			'classification' => $classification,
		];

		$applied = $this->withSelectionListEntry(applied: $applied, classification: $classification);

		if (empty($archiveConfig['bewaartermijnOverride']) === false) {
			$applied['bewaartermijn'] = $archiveConfig['bewaartermijnOverride'];
		}

		return $applied;
	}//end resolveArchivalDefaults()

	/**
	 * The defaults overwritten by the selection-list entry of the record's category, when it has one.
	 *
	 * @param array<string, mixed> $applied        The schema's defaults.
	 * @param string|null          $classification The record's category.
	 *
	 * @return array<string, mixed> The defaults.
	 */
	private function withSelectionListEntry(array $applied, ?string $classification): array {
		$entry = null;
		if ($classification !== null) {
			$entry = $this->rules->listResolver->entryFor(category: $classification);
		}

		if ($entry === null) {
			return $applied;
		}

		$data = $entry->getObject();
		$applied['archiefnominatie'] = ($data['archiefnominatie'] ?? 'nog_niet_bepaald');
		$applied['bewaartermijn'] = ($data['bewaartermijn'] ?? null);
		$applied['selectielijstBron'] = ($data['bron'] ?? null);
		$applied['provenance'] = $this->rules->listResolver->provenanceOf(entry: $entry);

		return $applied;
	}//end withSelectionListEntry()
}//end class
