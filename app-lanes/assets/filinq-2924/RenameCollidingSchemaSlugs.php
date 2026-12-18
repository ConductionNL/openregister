<?php

/**
 * Filinq RenameCollidingSchemaSlugs repair step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Moves filinq's `document` and `documentType` schemas onto `managedDocument` and
 * `managedDocumentType` IN PLACE, before the register import.
 *
 * OpenRegister's ImportHandler matches an existing schema by (application, slug). A slug
 * rename in the shipped register therefore creates a second schema and leaves every
 * object on the old one. The shard table is keyed on register and schema id, not on the
 * slug, so renaming the schema row keeps the objects attached.
 *
 * @category Repair
 * @package  OCA\Filinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://filinq.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Repair;

use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Renames filinq's colliding schema slugs in place, ahead of the register import.
 *
 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
 */
class RenameCollidingSchemaSlugs implements IRepairStep {
	/**
	 * Old slug => new slug.
	 *
	 * @var array<string, string>
	 */
	private const RENAMES = [
		'document'     => 'managedDocument',
		'documentType' => 'managedDocumentType',
	];

	/**
	 * The owning application, as stored on the schema row.
	 *
	 * @var string
	 */
	private const APPLICATION = 'filinq';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'Namespace the filinq schema slugs that collided with dossiq and opencatalogi';
	}//end getName()

	/**
	 * Rename each slug, unless that would be ambiguous.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 */
	public function run(IOutput $output): void {
		foreach (self::RENAMES as $from => $to) {
			$old = $this->schemaIds(slug: $from);
			$new = $this->schemaIds(slug: $to);
			if ($old === null || $new === null || $old === []) {
				$output->info('RenameCollidingSchemaSlugs: no filinq `' . $from . '` schema to rename.');
				continue;
			}

			if ($new !== [] || count($old) > 1) {
				// Both slugs present (an install that already ran the import) or a
				// duplicated old slug: each side may hold objects, so merging them
				// is not a call this step makes on its own.
				$this->logger->warning(
					'RenameCollidingSchemaSlugs: refusing to rename.',
					['from' => $from, 'to' => $to, 'old' => $old, 'new' => $new]
				);
				$output->warning('RenameCollidingSchemaSlugs: `' . $from . '` and `' . $to . '` both exist; resolve by hand.');
				continue;
			}

			try {
				$this->db->executeStatement(
					'UPDATE `*PREFIX*openregister_schemas` SET slug = ? WHERE id = ?',
					[$to, $old[0]]
				);
			} catch (Exception $e) {
				$this->logger->error(
					'RenameCollidingSchemaSlugs: rename failed; the import will create a second schema.',
					['from' => $from, 'id' => $old[0], 'exception' => $e->getMessage()]
				);
				$output->warning('RenameCollidingSchemaSlugs: renaming `' . $from . '` failed; see the log.');
				continue;
			}

			$output->info('RenameCollidingSchemaSlugs: schema ' . $old[0] . ' renamed `' . $from . '` -> `' . $to . '`; its objects stay attached.');
		}
	}//end run()

	/**
	 * Ids of filinq's schemas carrying the given slug.
	 *
	 * Scoped to filinq's rows, so dossiq's and opencatalogi's `document` are never touched.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<int, mixed>|null The ids, or null when the table cannot be read.
	 */
	private function schemaIds(string $slug): ?array {
		try {
			$rows = $this->db->executeQuery(
				'SELECT id FROM `*PREFIX*openregister_schemas` WHERE slug = ? AND application = ?',
				[$slug, self::APPLICATION]
			)->fetchAll(\PDO::FETCH_COLUMN);

			return array_values((array) $rows);
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameCollidingSchemaSlugs: could not read the schema table; skipping.',
				['slug' => $slug, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaIds()
}//end class
