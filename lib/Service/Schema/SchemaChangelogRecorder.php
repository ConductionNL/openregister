<?php

/**
 * SchemaChangelogRecorder: writes a schema's changelog entries.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Records an applied schema change in the changelog.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
class SchemaChangelogRecorder implements SchemaChangelogRecorderInterface {
	/**
	 * Constructor.
	 *
	 * @param SchemaChangelogMapperInterface $changelogMapper Changelog persistence.
	 * @param IUserSession                   $userSession     Current user resolution.
	 * @param LoggerInterface                $logger          Logger.
	 */
	public function __construct(
		private readonly SchemaChangelogMapperInterface $changelogMapper,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a changelog entry for a change that has changes.
	 *
	 * @param int                $schemaId The schema id.
	 * @param SchemaChangeRecord $record   The change set, acknowledgement, version and origin.
	 *
	 * @return SchemaChangelog|null The recorded entry, or null when the write failed.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	#[\Override]
	public function record(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog {
		$data = $this->changelogData(schemaId: $schemaId, record: $record);

		return $this->persistChangelog(data: $this->withAcknowledgement(data: $data, record: $record));
	}//end record()

	/**
	 * The newest breaking change recorded on a schema since a moment, or null when there is none.
	 *
	 * @param int      $schemaId The schema id.
	 * @param DateTime $since    The earliest moment that counts.
	 *
	 * @return SchemaChangelog|null
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	#[\Override]
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog {
		return $this->changelogMapper->findLatestBreakingSince(schemaId: $schemaId, since: $since);
	}//end latestBreakingSince()

	/**
	 * A breaking change's changelog fields with who acknowledged it, or warned about when nobody did.
	 *
	 * @param array<string, mixed> $data   The changelog fields.
	 * @param SchemaChangeRecord   $record The change set, acknowledgement and origin.
	 *
	 * @return array<string, mixed> The fields to record.
	 */
	private function withAcknowledgement(array $data, SchemaChangeRecord $record): array {
		if ($record->changeSet->isBreaking() === false) {
			return $data;
		}

		if ($record->acknowledged === false) {
			$this->warnUnacknowledged(data: $data, origin: $record->origin);
			return $data;
		}

		$data['acknowledgedBy'] = $data['actor'];
		$data['acknowledgedAt'] = new DateTime();

		return $data;
	}//end withAcknowledgement()

	/**
	 * The changelog fields every recorded change carries.
	 *
	 * @param int                $schemaId The schema id.
	 * @param SchemaChangeRecord $record   The change set and resulting version.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function changelogData(int $schemaId, SchemaChangeRecord $record): array {
		return [
			'schemaId' => $schemaId,
			'version' => $record->version,
			'classification' => $record->changeSet->getClassification(),
			'changes' => $record->changeSet->getChanges(),
			'actor' => $this->currentActor(),
		];
	}//end changelogData()

	/**
	 * Log an unacknowledged breaking change.
	 *
	 * Paths without a person to ask are recorded and logged, never refused (decided 29 Sep 2026).
	 *
	 * @param array<string, mixed> $data   The changelog fields.
	 * @param string|null          $origin Where the change came from.
	 *
	 * @return void
	 */
	private function warnUnacknowledged(array $data, ?string $origin): void {
		$this->logger->warning(
			'[SchemaVersioningService] An unacknowledged breaking schema change was recorded, not refused.',
			[
				'schema_id' => $data['schemaId'],
				'version' => $data['version'],
				'origin' => $origin,
				'actor' => $data['actor'],
				'changes' => $data['changes'],
			]
		);

	}//end warnUnacknowledged()

	/**
	 * Write a changelog entry; a failed write never breaks the update itself.
	 *
	 * @param array<string, mixed> $data The changelog fields.
	 *
	 * @return SchemaChangelog|null The entry, or null when the write failed.
	 */
	private function persistChangelog(array $data): ?SchemaChangelog {
		try {
			return $this->changelogMapper->createFromArray($data);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[SchemaVersioningService] Failed to record changelog',
				['schema_id' => $data['schemaId'], 'error' => $e->getMessage()]
			);
			return null;
		}

	}//end persistChangelog()

	/**
	 * The current acting user id, or 'system'.
	 *
	 * @return string The actor id.
	 */
	private function currentActor(): string {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			return $user->getUID();
		}

		return 'system';
	}//end currentActor()
}//end class
