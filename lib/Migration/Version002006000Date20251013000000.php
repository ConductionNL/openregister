<?php

/**
 * OpenRegister File Texts Table Migration
 *
 * This migration creates the oc_openregister_file_texts table to store
 * extracted text content from files for fast full-text search in SOLR,
 * text chunking for AI/ML processing, and avoiding repeated file parsing.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version002006000Date20251013000000 extends SimpleMigrationStep {
	/**
	 * The columns of openregister_file_texts: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const FILE_TEXT_COLUMNS = [
		'id'                => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20, 'unsigned' => true]],
		'file_id' => [
			Types::BIGINT,
			[
				'notnull' => true,
				'length' => 20,
				'unsigned' => true,
				'comment' => 'Nextcloud file ID from oc_filecache',
			],
		],
		'file_path'         => [Types::STRING, ['notnull' => true, 'length' => 4000, 'comment' => 'Full file path in Nextcloud']],
		'file_name'         => [Types::STRING, ['notnull' => true, 'length' => 255, 'comment' => 'File name with extension']],
		'mime_type'         => [Types::STRING, ['notnull' => true, 'length' => 255, 'comment' => 'MIME type (application/pdf, text/plain, etc.)']],
		'file_size'         => [Types::BIGINT, ['notnull' => true, 'length' => 20, 'unsigned' => true, 'comment' => 'File size in bytes']],
		'file_checksum'     => [Types::STRING, ['notnull' => false, 'length' => 64, 'comment' => 'File checksum for change detection']],
		'text_content'      => [Types::TEXT, ['notnull' => false, 'length' => 16777215, 'comment' => 'Extracted text content from file']],
		'text_length' => [
			Types::INTEGER,
			[
				'notnull' => true,
				'default' => 0,
				'unsigned' => true,
				'comment' => 'Length of extracted text in characters',
			],
		],
		'extraction_method' => [
			Types::STRING,
			[
				'notnull' => true,
				'length' => 50,
				'default' => 'text_extract',
				'comment' => 'Method used: text_extract, ocr, tika, api',
			],
		],
		'extraction_status' => [
			Types::STRING,
			[
				'notnull' => true,
				'length' => 20,
				'default' => 'pending',
				'comment' => 'Status: pending, processing, completed, failed, skipped',
			],
		],
		'extraction_error'  => [Types::TEXT, ['notnull' => false, 'comment' => 'Error message if extraction failed']],
		'chunked'           => [Types::BOOLEAN, ['notnull' => true, 'default' => false, 'comment' => 'Whether text has been chunked']],
		'chunk_count'       => [Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true, 'comment' => 'Number of chunks created']],
		'indexed_in_solr'   => [Types::BOOLEAN, ['notnull' => true, 'default' => false, 'comment' => 'Whether text has been indexed in SOLR']],
		'vectorized' => [
			Types::BOOLEAN,
			[
				'notnull' => true,
				'default' => false,
				'comment' => 'Whether text has been vectorized for semantic search',
			],
		],
		'created_at'        => [Types::DATETIME, ['notnull' => true, 'comment' => 'When record was created']],
		'updated_at'        => [Types::DATETIME, ['notnull' => true, 'comment' => 'When record was last updated']],
		'extracted_at'      => [Types::DATETIME, ['notnull' => false, 'comment' => 'When text extraction completed']],
	];

	/**
	 * The indexes of openregister_file_texts: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const FILE_TEXT_INDEXES = [
		'file_texts_file_id_idx'    => [['file_id'], false],
		'file_texts_status_idx'     => [['extraction_status'], false],
		'file_texts_mime_idx'       => [['mime_type'], false],
		'file_texts_solr_idx'       => [['indexed_in_solr'], false],
		'file_texts_vector_idx'     => [['vectorized'], false],
		'file_texts_created_idx'    => [['created_at'], false],
		'file_texts_file_id_unique' => [['file_id'], true],
	];

	/**
	 * Create file texts table for storing extracted text content.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper Modified schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_file_texts') === false) {
			(new TableBlueprint(columns: self::FILE_TEXT_COLUMNS, indexes: self::FILE_TEXT_INDEXES))
				->createIn(schema: $schema, tableName: 'openregister_file_texts');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Post-schema change hook for logging.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: 'File texts table created successfully');
	}//end postSchemaChange()
}//end class
