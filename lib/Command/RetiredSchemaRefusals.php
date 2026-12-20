<?php

/**
 * OpenRegister retired schema refusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface;
use OCA\OpenRegister\Service\SchemaTeardownOverride;

/**
 * Why prune-retired-schemas skips a schema (archival records, kept rows) and
 * the note it prints on a forced removal. Split out of PruneRetiredSchemasCommand.
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
 */
final class RetiredSchemaRefusals {
	/**
	 * Hold the cascade service, which counts the kept rows.
	 *
	 * @param SchemaTeardownInterface $deletionService Cascade teardown (objects, tables, row).
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-schema-retired-from-a-descriptor-must-be-removable-from-the-instance
	 */
	public function __construct(
		private readonly SchemaTeardownInterface $deletionService,
	) {
	}//end __construct()

	/**
	 * Why this schema is skipped, told here as well as in the service.
	 *
	 * The operator reads which flag lifts the refusal instead of a raw exception.
	 * The archival condition comes from the production predicate the other delete
	 * doors read, not from a second reading of the annotation.
	 *
	 * @param Schema                 $schema   The schema to prune.
	 * @param SchemaTeardownOverride $override What the operator lifted.
	 *
	 * @return string|null The line to print, or null when the schema may go.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	public function refusalOf(Schema $schema, SchemaTeardownOverride $override): ?string {
		if ($schema->hasArchivalAnnotation() === true && $override->archivalSchema === false) {
			return '  <comment>SKIP: declares x-openregister-archival, so its objects are '
				. 'legally retained records. Re-run with --force-archival to destroy them.</comment>';
		}

		return $this->keptRowsRefusal(schema: $schema, override: $override);
	}//end refusalOf()

	/**
	 * The kept-rows refusal, unless the operator lifted it.
	 *
	 * @param Schema                 $schema   The schema to prune.
	 * @param SchemaTeardownOverride $override What the operator lifted.
	 *
	 * @return string|null The line to print, or null when the schema may go.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	private function keptRowsRefusal(Schema $schema, SchemaTeardownOverride $override): ?string {
		if ($override->keptRows === true) {
			return null;
		}

		$keptRows = $this->deletionService->countKeptRows(schema: $schema);
		if ($keptRows === 0) {
			return null;
		}

		return sprintf(
			'  <comment>SKIP: holds %d frozen, archived, locked or unreadable row(s). '
			. 'Re-run with --force-kept-rows to destroy them.</comment>',
			$keptRows
		);
	}//end keptRowsRefusal()

	/**
	 * The note that marks protected records in the command's output.
	 *
	 * @param Schema $schema The schema being pruned.
	 *
	 * @return string The note, empty when nothing protected goes.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-schema-teardown-refuses-kept-rows-unless-forced-on-the-command-line
	 */
	public function forcedNote(Schema $schema): string {
		$note = '';
		if ($schema->hasArchivalAnnotation() === true) {
			$note = ' <comment>(ARCHIVAL RECORDS)</comment>';
		}

		$keptRows = $this->deletionService->countKeptRows(schema: $schema);
		if ($keptRows > 0) {
			$note .= sprintf(' <comment>(%d KEPT ROWS)</comment>', $keptRows);
		}

		return $note;
	}//end forcedNote()
}//end class
