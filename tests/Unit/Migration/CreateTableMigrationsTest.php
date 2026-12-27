<?php

/**
 * Forty-seven migrations, from October 2025 to October 2026, whose step only creates tables.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version002003000Date20251013000000;
use OCA\OpenRegister\Migration\Version002004000Date20251013000000;
use OCA\OpenRegister\Migration\Version002006000Date20251013000000;
use OCA\OpenRegister\Migration\Version1Date20240924200009;
use OCA\OpenRegister\Migration\Version1Date20241216094112;
use OCA\OpenRegister\Migration\Version1Date20250712080102;
use OCA\OpenRegister\Migration\Version1Date20251101120000;
use OCA\OpenRegister\Migration\Version1Date20251102140000;
use OCA\OpenRegister\Migration\Version1Date20251102160000;
use OCA\OpenRegister\Migration\Version1Date20251107150000;
use OCA\OpenRegister\Migration\Version1Date20251120210000;
use OCA\OpenRegister\Migration\Version1Date20251128120000;
use OCA\OpenRegister\Migration\Version1Date20260106000000;
use OCA\OpenRegister\Migration\Version1Date20260306000000;
use OCA\OpenRegister\Migration\Version1Date20260306100000;
use OCA\OpenRegister\Migration\Version1Date20260307000000;
use OCA\OpenRegister\Migration\Version1Date20260325000001;
use OCA\OpenRegister\Migration\Version1Date20260325000002;
use OCA\OpenRegister\Migration\Version1Date20260430120000;
use OCA\OpenRegister\Migration\Version1Date20260430160000;
use OCA\OpenRegister\Migration\Version1Date20260501100000;
use OCA\OpenRegister\Migration\Version1Date20260502190000;
use OCA\OpenRegister\Migration\Version1Date20260502200000;
use OCA\OpenRegister\Migration\Version1Date20260511100000;
use OCA\OpenRegister\Migration\Version1Date20260511120000;
use OCA\OpenRegister\Migration\Version1Date20260524120000;
use OCA\OpenRegister\Migration\Version1Date20260611000000;
use OCA\OpenRegister\Migration\Version1Date20260612000000;
use OCA\OpenRegister\Migration\Version1Date20260614000000;
use OCA\OpenRegister\Migration\Version1Date20260614110000;
use OCA\OpenRegister\Migration\Version1Date20260614120000;
use OCA\OpenRegister\Migration\Version1Date20260615000000;
use OCA\OpenRegister\Migration\Version1Date20260615130000;
use OCA\OpenRegister\Migration\Version1Date20260625000000;
use OCA\OpenRegister\Migration\Version1Date20260706000000;
use OCA\OpenRegister\Migration\Version1Date20260710000000;
use OCA\OpenRegister\Migration\Version1Date20260712120000;
use OCA\OpenRegister\Migration\Version1Date20260713000000;
use OCA\OpenRegister\Migration\Version1Date20260714100000;
use OCA\OpenRegister\Migration\Version1Date20260724120000;
use OCA\OpenRegister\Migration\Version1Date20260731080000;
use OCA\OpenRegister\Migration\Version1Date20260810140000;
use OCA\OpenRegister\Migration\Version1Date20260824220000;
use OCA\OpenRegister\Migration\Version1Date20260901130000;
use OCA\OpenRegister\Migration\Version1Date20260901160000;
use OCA\OpenRegister\Migration\Version1Date20260922123000;
use OCA\OpenRegister\Migration\Version1Date20261024200000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step creates its tables with every column and index on a fresh install, creates only
 * the tables that are missing when some already exist, and changes nothing when run again.
 *
 * The schema is a small stateful fake: what the step adds is there for its later checks, as
 * on a real schema, and a column or index added twice is recorded so a test fails on it.
 *
 * @covers \OCA\OpenRegister\Migration\Version002003000Date20251013000000
 * @covers \OCA\OpenRegister\Migration\Version002004000Date20251013000000
 * @covers \OCA\OpenRegister\Migration\Version002006000Date20251013000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20240924200009
 * @covers \OCA\OpenRegister\Migration\Version1Date20241216094112
 * @covers \OCA\OpenRegister\Migration\Version1Date20250712080102
 * @covers \OCA\OpenRegister\Migration\Version1Date20251101120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251102140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251102160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251107150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251120210000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251128120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260106000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260306000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260306100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260307000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260325000001
 * @covers \OCA\OpenRegister\Migration\Version1Date20260325000002
 * @covers \OCA\OpenRegister\Migration\Version1Date20260430120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260430160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260501100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260502190000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260502200000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260511100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260511120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260524120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260611000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260612000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260614000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260614110000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260614120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260615000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260615130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260625000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260706000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260710000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260712120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260713000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260714100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260724120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260731080000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260810140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260824220000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260922123000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261024200000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class CreateTableMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns, indexes, primary].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>, primary: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Tables the step created, in order.
	 *
	 * @var list<string>
	 */
	private array $created = [];

	/**
	 * Columns and indexes added to a table that already had them.
	 *
	 * @var list<string>
	 */
	private array $duplicates = [];

	/**
	 * Per step: the class and its tables, each with its columns (in order) and indexes.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function steps(): array {
		return [
			'Version002003000Date20251013000000' => [
				Version002003000Date20251013000000::class,
				[
					'openregister_vectors' => [
						['id', 'entity_type', 'entity_id', 'chunk_index', 'total_chunks', 'chunk_text', 'embedding', 'embedding_model', 'embedding_dimensions', 'metadata', 'created_at', 'updated_at'],
						['openreg_vec_entity_idx', 'openreg_vec_chunk_idx', 'openreg_vec_model_idx', 'openreg_vec_created_idx'],
					],
				],
			],
			'Version002004000Date20251013000000' => [
				Version002004000Date20251013000000::class,
				[
					'openregister_chat_history' => [
						['id', 'user_id', 'user_message', 'ai_response', 'context_sources', 'feedback', 'created_at'],
						['idx_chat_user_id', 'idx_chat_created_at', 'idx_chat_user_created'],
					],
				],
			],
			'Version002006000Date20251013000000' => [
				Version002006000Date20251013000000::class,
				[
					'openregister_file_texts' => [
						['id', 'file_id', 'file_path', 'file_name', 'mime_type', 'file_size', 'file_checksum', 'text_content', 'text_length', 'extraction_method', 'extraction_status', 'extraction_error', 'chunked', 'chunk_count', 'indexed_in_solr', 'vectorized', 'created_at', 'updated_at', 'extracted_at'],
						['file_texts_file_id_idx', 'file_texts_status_idx', 'file_texts_mime_idx', 'file_texts_solr_idx', 'file_texts_vector_idx', 'file_texts_created_idx', 'file_texts_file_id_unique'],
					],
				],
			],
			'Version1Date20240924200009' => [
				Version1Date20240924200009::class,
				[
					'openregister_sources' => [
						['id', 'uuid', 'title', 'description', 'version', 'database_url', 'type', 'updated', 'created'],
						['register_sources_title_index', 'register_sources_type_index', 'register_sources_uuid_index'],
					],
					'openregister_schemas' => [
						['id', 'uuid', 'version', 'title', 'description', 'summary', 'required', 'properties', 'updated', 'created'],
						['register_schemas_title_index', 'register_schemas_uuid_index'],
					],
					'openregister_registers' => [
						['id', 'uuid', 'version', 'title', 'description', 'schemas', 'source', 'table_prefix', 'updated', 'created'],
						['registers_title_index', 'registers_source_index', 'registers_uuid_index'],
					],
					'openregister_objects' => [
						['id', 'uuid', 'version', 'register', 'schema', 'object', 'updated', 'created'],
						['object_entity_uuid', 'object_entity_register', 'object_entity_schema'],
					],
				],
			],
			'Version1Date20241216094112' => [
				Version1Date20241216094112::class,
				[
					'openregister_files' => [
						['id', 'uuid', 'filename', 'download_url', 'share_url', 'access_url', 'extension', 'checksum', 'source', 'user_id', 'created', 'updated', 'file_path'],
						[],
					],
				],
			],
			'Version1Date20250712080102' => [
				Version1Date20250712080102::class,
				[
					'openregister_search_trails' => [
						['id', 'uuid', 'search_term', 'query_parameters', 'filters', 'sort_parameters', 'result_count', 'total_results', 'register', 'schema', 'register_uuid', 'schema_uuid', 'user', 'user_name', 'session', 'ip_address', 'user_agent', 'request_uri', 'http_method', 'response_time', 'page', 'limit', 'offset', 'facets_requested', 'facetable_requested', 'published_only', 'execution_type', 'organisation_id', 'organisation_id_type', 'created', 'expires'],
						['search_trails_uuid_index', 'search_trails_search_term_index', 'search_trails_register_index', 'search_trails_schema_index', 'search_trails_user_index', 'search_trails_ip_address_index', 'search_trails_created_index', 'search_trails_expires_index', 'search_trails_execution_type_index', 'search_trails_register_schema_index', 'search_trails_created_register_index', 'search_trails_user_created_index'],
					],
				],
			],
			'Version1Date20251101120000' => [
				Version1Date20251101120000::class,
				[
					'openregister_applications' => [
						['id', 'uuid', 'name', 'description', 'version', 'organisation', 'active', 'configurations', 'registers', 'schemas', 'storage_quota', 'bandwidth_quota', 'request_quota', 'owner', 'created', 'updated'],
						['applications_uuid_index', 'applications_name_index', 'applications_organisation_index', 'applications_owner_index', 'applications_active_index'],
					],
				],
			],
			'Version1Date20251102140000' => [
				Version1Date20251102140000::class,
				[
					'openregister_views' => [
						['id', 'uuid', 'name', 'description', 'owner', 'is_public', 'is_default', 'query', 'favored_by', 'created', 'updated'],
						['views_uuid_index', 'views_owner_index', 'views_public_index', 'views_default_index', 'views_owner_default_index'],
					],
				],
			],
			'Version1Date20251102160000' => [
				Version1Date20251102160000::class,
				[
					'openregister_agents' => [
						['id', 'uuid', 'name', 'description', 'type', 'provider', 'model', 'prompt', 'temperature', 'max_tokens', 'configuration', 'organisation', 'owner', 'active', 'enable_rag', 'rag_search_mode', 'rag_num_sources', 'rag_include_files', 'rag_include_objects', 'request_quota', 'token_quota', 'groups', 'created', 'updated'],
						['agents_uuid_index', 'agents_organisation_index', 'agents_owner_index'],
					],
				],
			],
			'Version1Date20251107150000' => [
				Version1Date20251107150000::class,
				[
					'openregister_feedback' => [
						['id', 'uuid', 'message_id', 'conversation_id', 'agent_id', 'user_id', 'organisation', 'type', 'comment', 'created', 'updated'],
						['openregister_feedback_uuid', 'openregister_feedback_message', 'openregister_feedback_conv', 'openregister_feedback_agent', 'openregister_feedback_user', 'openregister_feedback_org', 'openregister_feedback_type', 'openregister_feedback_msg_user'],
					],
				],
			],
			'Version1Date20251120210000' => [
				Version1Date20251120210000::class,
				[
					'openregister_webhooks' => [
						['id', 'uuid', 'name', 'url', 'method', 'events', 'headers', 'secret', 'enabled', 'organisation', 'filters', 'retry_policy', 'max_retries', 'timeout', 'last_triggered_at', 'last_success_at', 'last_failure_at', 'total_deliveries', 'successful_deliveries', 'failed_deliveries', 'created', 'updated', 'configuration'],
						['openregister_webhooks_uuid', 'openregister_webhooks_org', 'openregister_webhooks_enabled'],
					],
					'openregister_webhook_logs' => [
						['id', 'webhook', 'event_class', 'payload', 'url', 'method', 'success', 'status_code', 'request_body', 'response_body', 'error_message', 'attempt', 'next_retry_at', 'created'],
						['webhook_logs_webhook_idx', 'webhook_logs_next_retry_at_idx', 'webhook_logs_created_idx'],
					],
				],
			],
			'Version1Date20251128120000' => [
				Version1Date20251128120000::class,
				[
					'openregister_endpoints' => [
						['id', 'uuid', 'name', 'description', 'reference', 'version', 'endpoint', 'endpoint_array', 'endpoint_regex', 'method', 'target_type', 'target_id', 'conditions', 'input_mapping', 'output_mapping', 'rules', 'configurations', 'slug', 'groups', 'organisation', 'created', 'updated'],
						['endpoints_uuid_index', 'endpoints_target_type_index', 'endpoints_target_id_index', 'endpoints_slug_index', 'endpoints_organisation_index'],
					],
					'openregister_endpoint_logs' => [
						['id', 'uuid', 'status_code', 'status_message', 'request', 'response', 'endpoint_id', 'user_id', 'session_id', 'expires', 'created', 'size'],
						['endpoint_logs_uuid_index', 'endpoint_logs_endpoint_id_index', 'endpoint_logs_expires_index', 'endpoint_logs_created_index'],
					],
				],
			],
			'Version1Date20260106000000' => [
				Version1Date20260106000000::class,
				[
					'openregister_mappings' => [
						['id', 'uuid', 'reference', 'version', 'name', 'description', 'mapping', 'unset', 'cast', 'pass_through', 'configurations', 'slug', 'organisation', 'created', 'updated'],
						['openreg_mappings_uuid_idx', 'openreg_mappings_name_idx', 'openreg_mappings_slug_idx', 'openreg_mappings_org_idx'],
					],
				],
			],
			'Version1Date20260306000000' => [
				Version1Date20260306000000::class,
				[
					'openregister_workflow_engines' => [
						['id', 'uuid', 'name', 'engine_type', 'base_url', 'auth_type', 'auth_config', 'enabled', 'default_timeout', 'health_status', 'last_health_check', 'created', 'updated'],
						['openreg_wfengine_uuid_idx', 'openreg_wfengine_type_idx'],
					],
				],
			],
			'Version1Date20260306100000' => [
				Version1Date20260306100000::class,
				[
					'openregister_deployed_workflows' => [
						['id', 'uuid', 'name', 'engine', 'engine_workflow_id', 'source_hash', 'attached_schema', 'attached_event', 'import_source', 'version', 'created', 'updated'],
						['openreg_dwf_name_engine_idx', 'openreg_dwf_uuid_idx', 'openreg_dwf_schema_idx', 'openreg_dwf_source_idx'],
					],
				],
			],
			'Version1Date20260307000000' => [
				Version1Date20260307000000::class,
				[
					'openregister_consumers' => [
						['id', 'uuid', 'name', 'description', 'domains', 'ips', 'authorization_type', 'authorization_configuration', 'user_id', 'created', 'updated'],
						['or_consumers_uuid_idx', 'or_consumers_name_idx'],
					],
				],
			],
			'Version1Date20260325000001' => [
				Version1Date20260325000001::class,
				[
					'openregister_workflow_executions' => [
						['id', 'uuid', 'hook_id', 'event_type', 'object_uuid', 'schema_id', 'register_id', 'engine', 'workflow_id', 'mode', 'status', 'duration_ms', 'errors', 'metadata', 'payload', 'executed_at'],
						['or_wfexec_obj_uuid', 'or_wfexec_schema', 'or_wfexec_hook', 'or_wfexec_status', 'or_wfexec_exec_at'],
					],
				],
			],
			'Version1Date20260325000002' => [
				Version1Date20260325000002::class,
				[
					'openregister_scheduled_workflows' => [
						['id', 'uuid', 'name', 'engine', 'workflow_id', 'register_id', 'schema_id', 'interval_sec', 'enabled', 'payload', 'last_run', 'last_status', 'created', 'updated'],
						[],
					],
				],
			],
			'Version1Date20260430120000' => [
				Version1Date20260430120000::class,
				[
					'openregister_translations' => [
						['id', 'object_uuid', 'property', 'language', 'value', 'status', 'translator', 'updated'],
						['idx_translations_slot', 'idx_translations_language', 'idx_translations_status', 'idx_translations_object'],
					],
				],
			],
			'Version1Date20260430160000' => [
				Version1Date20260430160000::class,
				[
					'openregister_verwerkingsactiviteiten' => [
						['id', 'uuid', 'code', 'naam', 'beschrijving', 'doelbinding', 'rechtsgrond', 'categorieen_betrokkenen', 'categorieen_persoonsgegevens', 'bewaartermijn', 'ontvangers', 'doorgifte_buiten_eu', 'technische_maatregelen', 'organisatorische_maatregelen', 'verwerkingsverantwoordelijke', 'contactgegevens_fg', 'organisation_id', 'status', 'created', 'updated'],
						['idx_vrw_uuid', 'idx_vrw_code', 'idx_vrw_organisation', 'idx_vrw_status'],
					],
				],
			],
			'Version1Date20260501100000' => [
				Version1Date20260501100000::class,
				[
					'openregister_notification_history' => [
						['id', 'rule_id', 'schema_id', 'register_id', 'object_uuid', 'channel', 'recipient', 'subject', 'status', 'error_message', 'locale', 'dispatched_at'],
						['or_notif_hist_obj_idx', 'or_notif_hist_rule_idx', 'or_notif_hist_recip_idx'],
					],
				],
			],
			'Version1Date20260502190000' => [
				Version1Date20260502190000::class,
				[
					'openregister_notification_readstate' => [
						['id', 'user_id', 'notification_id', 'read_at'],
						['idx_or_readstate_uid_nid', 'idx_or_readstate_user_id'],
					],
				],
			],
			'Version1Date20260502200000' => [
				Version1Date20260502200000::class,
				[
					'openregister_notification_subscriptions' => [
						['id', 'user_id', 'register_id', 'schema_id', 'created'],
						['idx_or_subs_uid_reg_sch', 'idx_or_subs_user_id', 'idx_or_subs_reg_sch'],
					],
				],
			],
			'Version1Date20260511100000' => [
				Version1Date20260511100000::class,
				[
					'openregister_tenant_keys' => [
						['id', 'tenant_id', 'encrypted_key', 'status', 'created_at'],
						['idx_or_tkeys_tenant_status', 'idx_or_tkeys_tenant_id'],
					],
				],
			],
			'Version1Date20260511120000' => [
				Version1Date20260511120000::class,
				[
					'openregister_notif_dispatch_log' => [
						['id', 'notification_slug', 'idempotency_key', 'dispatched_at'],
						['idx_or_ndl_slug_key', 'idx_or_ndl_dispatched_at'],
					],
				],
			],
			'Version1Date20260524120000' => [
				Version1Date20260524120000::class,
				[
					'openregister_calendar_links' => [
						['id', 'object_uuid', 'register_id', 'schema_id', 'calendar_uri', 'calendar_id', 'event_uid', 'event_uri', 'summary', 'dtstart', 'dtend', 'location', 'linked_by', 'linked_at', 'tagged_with_xor'],
						['idx_cal_link_unique', 'idx_cal_link_object', 'idx_cal_link_register', 'idx_cal_link_schema', 'idx_cal_link_event_uid'],
					],
				],
			],
			'Version1Date20260611000000' => [
				Version1Date20260611000000::class,
				[
					'openregister_anonymisation_log' => [
						['id', 'file_id', 'object_uuid', 'register_id', 'schema_id', 'mime_type', 'engine', 'status', 'reason', 'sanitization', 'replacements', 'duration_ms', 'created'],
						['idx_anonlog_file', 'idx_anonlog_object', 'idx_anonlog_register', 'idx_anonlog_schema', 'idx_anonlog_created'],
					],
				],
			],
			'Version1Date20260612000000' => [
				Version1Date20260612000000::class,
				[
					'openregister_notification_dedupe' => [
						['id', 'schema_id', 'rule_key', 'object_uuid', 'fingerprint', 'dispatched_at', 'seen_at'],
						['idx_notifdedup_triple', 'idx_notifdedup_object', 'idx_notifdedup_seen'],
					],
				],
			],
			'Version1Date20260614000000' => [
				Version1Date20260614000000::class,
				[
					'openregister_processing_log' => [
						['id', 'uuid', 'activity_id', 'action', 'actor', 'channel', 'register_id', 'schema_id', 'object_uuid', 'subject_id_type', 'subject_id_value', 'object_count', 'confidential', 'organisation_id', 'created'],
						['idx_proclog_uuid', 'idx_proclog_subject', 'idx_proclog_slice', 'idx_proclog_created', 'idx_proclog_actor'],
					],
				],
			],
			'Version1Date20260614110000' => [
				Version1Date20260614110000::class,
				[
					'openregister_sync_records' => [
						['id', 'uuid', 'source_id', 'execution_id', 'external_id', 'status', 'object_uuid', 'content_hash', 'raw_data', 'error_message', 'attempts', 'organisation', 'created', 'updated'],
						['idx_syncrec_uuid', 'idx_syncrec_exec', 'idx_syncrec_src_status', 'idx_syncrec_src_ext'],
					],
				],
			],
			'Version1Date20260614120000' => [
				Version1Date20260614120000::class,
				[
					'openregister_schema_changelog' => [
						['id', 'schema_id', 'version', 'classification', 'changes', 'actor', 'acknowledged_by', 'acknowledged_at', 'created'],
						['idx_or_schchg_schema'],
					],
					'openregister_schema_runs' => [
						['id', 'uuid', 'schema_id', 'register_id', 'type', 'state', 'proposed_definition', 'plan', 'options', 'processed', 'total', 'cursor', 'report', 'started_by', 'rolled_back_from', 'created', 'updated'],
						['idx_or_schrun_uuid', 'idx_or_schrun_sch_state'],
					],
					'openregister_schema_run_entries' => [
						['id', 'run_id', 'object_uuid', 'outcome', 'message', 'pre_version', 'post_version', 'pre_data'],
						['idx_or_schrunent_run', 'idx_or_schrunent_outcome'],
					],
				],
			],
			'Version1Date20260615000000' => [
				Version1Date20260615000000::class,
				[
					'openregister_case_tokens' => [
						['id', 'token', 'object_uuid', 'register_id', 'schema_id', 'label', 'created_by', 'created_at', 'expires_at', 'revoked_at'],
						['idx_or_casetok_token', 'idx_or_casetok_object'],
					],
					'openregister_analytics_series' => [
						['id', 'series_key', 'register_id', 'schema_id', 'title', 'chart_type', 'labels', 'datasets', 'visibility', 'created_by', 'created_at', 'updated_at'],
						['idx_or_anaser_key', 'idx_or_anaser_scope'],
					],
				],
			],
			'Version1Date20260615130000' => [
				Version1Date20260615130000::class,
				[
					'openregister_push_subscriptions' => [
						['id', 'user_id', 'endpoint', 'p256dh', 'auth', 'user_agent', 'created_at'],
						['idx_or_push_sub_user', 'idx_or_push_sub_endpoint'],
					],
				],
			],
			'Version1Date20260625000000' => [
				Version1Date20260625000000::class,
				[
					'openregister_sequences' => [
						['id', 'register_id', 'schema_id', 'scope_key', 'next_value'],
						['idx_or_seq_scope'],
					],
				],
			],
			'Version1Date20260706000000' => [
				Version1Date20260706000000::class,
				[
					'openregister_handoff_queue' => [
						['id', 'source_object_uuid', 'source_register', 'source_schema', 'handoff_id', 'target_kind', 'requesting_user', 'correlation_id', 'mapping_hash', 'status', 'attempt', 'last_error', 'created', 'last_attempt_at', 'executed_at'],
						['or_handoffq_status_kind', 'or_handoffq_src_uuid'],
					],
				],
			],
			'Version1Date20260710000000' => [
				Version1Date20260710000000::class,
				[
					'openregister_federated_shares' => [
						['id', 'uuid', 'direction', 'remote_instance_url', 'remote_provider_id', 'share_token', 'scope', 'register', 'schema', 'object_uri', 'query_filter', 'permissions', 'organisation', 'shared_with', 'status', 'created', 'updated'],
						['or_fedshare_token', 'or_fedshare_org_dir', 'or_fedshare_reg_sch'],
					],
				],
			],
			'Version1Date20260712120000' => [
				Version1Date20260712120000::class,
				[
					'openregister_notification_queue' => [
						['id', 'schema_id', 'rule_key', 'recipient', 'reason', 'object_uuid', 'payload', 'due_at_hint', 'created_at'],
						['idx_notifqueue_recip_reason', 'idx_notifqueue_due_hint', 'idx_notifqueue_rule_recip'],
					],
				],
			],
			'Version1Date20260713000000' => [
				Version1Date20260713000000::class,
				[
					'openregister_scheduled_reports' => [
						['id', 'owner', 'name', 'register_id', 'schema_id', 'filters', 'format', 'schedule_type', 'schedule_hour', 'schedule_day_of_week', 'schedule_day_of_month', 'delivery_folder', 'enabled', 'last_run_at', 'last_status', 'last_error', 'created_at', 'updated_at'],
						['idx_or_sched_report_owner', 'idx_or_sched_report_enabled'],
					],
				],
			],
			'Version1Date20260714100000' => [
				Version1Date20260714100000::class,
				[
					'openregister_migration_packs' => [
						['id', 'pack_slug', 'name', 'source_format', 'version', 'definition', 'builtin', 'owner', 'created_at', 'updated_at'],
						['idx_or_migration_pack_slug'],
					],
				],
			],
			'Version1Date20260724120000' => [
				Version1Date20260724120000::class,
				[
					'openregister_flow_runs' => [
						['id', 'uuid', 'flow_id', 'status', 'marking', 'items', 'context', 'log', 'subject_uuid', 'subject_register', 'subject_schema', 'triggered_by', 'trigger', 'organisation', 'error', 'resume_at', 'parent_run_uuid', 'created', 'updated'],
						['or_flowrun_uuid_idx', 'or_flowrun_status_idx', 'or_flowrun_due_idx', 'or_flowrun_flow_idx', 'or_flowrun_updated_idx', 'or_flowrun_parent_idx'],
					],
				],
			],
			'Version1Date20260731080000' => [
				Version1Date20260731080000::class,
				[
					'openregister_flow_state' => [
						['id', 'flow_id', 'state', 'updated'],
						['or_flowstate_flow_uq'],
					],
				],
			],
			'Version1Date20260810140000' => [
				Version1Date20260810140000::class,
				[
					'openregister_flow_triggers' => [
						['id', 'flow_uuid', 'event', 'register', 'schema_slug', 'enabled'],
						['or_flowtrig_match_idx', 'or_flowtrig_flow_idx'],
					],
				],
			],
			'Version1Date20260824220000' => [
				Version1Date20260824220000::class,
				[
					'openregister_delegation_grants' => [
						['id', 'uuid', 'principal', 'acting_as', 'scope', 'status', 'granted_by', 'reason', 'organisation', 'requested_at', 'answered_at', 'expires_at', 'revoked_at'],
						['or_delgrant_uuid', 'or_delgrant_pair', 'or_delgrant_inbox'],
					],
				],
			],
			'Version1Date20260901130000' => [
				Version1Date20260901130000::class,
				[
					'openregister_task_projections' => [
						['id', 'task_uuid', 'surface', 'assignee', 'calendar_id', 'object_uri', 'rendered_hash', 'rendered_at'],
						['or_task_proj_task_surface', 'or_task_proj_calendar_uri'],
					],
				],
			],
			'Version1Date20260901160000' => [
				Version1Date20260901160000::class,
				[
					'openregister_portal_deliveries' => [
						['id', 'uuid', 'task_uuid', 'party_reference', 'channel', 'kind', 'state', 'message', 'error', 'requested_at', 'delivered_at', 'created'],
						['or_portaldeliv_uuid_idx', 'or_portaldeliv_task_idx', 'or_portaldeliv_state_idx', 'or_portaldeliv_party_idx'],
					],
				],
			],
			'Version1Date20260922123000' => [
				Version1Date20260922123000::class,
				[
					'openregister_export_runs' => [
						['id', 'uuid', 'source', 'profile', 'actor', 'register_name', 'schema_name', 'format', 'filename', 'row_count', 'file_id', 'file_path', 'download_count', 'retention_seconds', 'status', 'produced_at', 'expires_at', 'created', 'updated'],
						['idx_or_exprun_uuid', 'idx_or_exprun_actor', 'idx_or_exprun_due'],
					],
				],
			],
			'Version1Date20261024200000' => [
				Version1Date20261024200000::class,
				[
					'openregister_file_restrictions' => [
						['id', 'file_id', 'user_ids', 'group_ids', 'reason', 'set_by', 'set_at'],
						['or_file_restr_file_uniq'],
					],
				],
			],
		];
	}//end steps()

	/**
	 * On a fresh install the step creates every table, in order, with every column in order,
	 * every index, and `id` as the primary key.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables Its tables.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testAFreshInstallCreatesEveryTable(string $class, array $tables): void {
		$this->runStep($class);

		$this->assertSame(array_keys($tables), $this->created);
		foreach ($tables as $name => [$columns, $indexes]) {
			$this->assertSame($columns, $this->tables[$name]['columns'], $name);
			$this->assertEqualsCanonicalizing($indexes, $this->tables[$name]['indexes'], $name);
			$this->assertSame(['id'], $this->tables[$name]['primary'], $name);
		}

		$this->assertSame([], $this->duplicates);
	}//end testAFreshInstallCreatesEveryTable()

	/**
	 * Run a second time, on the schema it produced, the step creates and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables Its tables.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testASecondRunChangesNothing(string $class, array $tables): void {
		$this->runStep($class);
		$after = $this->tables;
		$this->created = [];

		$this->runStep($class);

		$this->assertSame([], $this->created);
		$this->assertSame($after, $this->tables);
		$this->assertSame([], $this->duplicates);
		$this->assertNotSame([], $tables);
	}//end testASecondRunChangesNothing()

	/**
	 * When one of its tables already exists, the step leaves that table as it is and still
	 * creates the others.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables Its tables.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testAnExistingTableIsLeftAlone(string $class, array $tables): void {
		$existing = array_key_last($tables);
		$this->tables[$existing] = ['columns' => ['id'], 'indexes' => [], 'primary' => ['id']];

		$this->runStep($class);

		$this->assertSame(array_values(array_diff(array_keys($tables), [$existing])), $this->created);
		$this->assertSame(['columns' => ['id'], 'indexes' => [], 'primary' => ['id']], $this->tables[$existing]);
		$this->assertSame([], $this->duplicates);
	}//end testAnExistingTableIsLeftAlone()

	/**
	 * Runs the step against the fake schema.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 */
	private function runStep(string $class): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => isset($this->tables[$name]));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) {
				$this->created[] = $name;
				$this->tables[$name] = ['columns' => [], 'indexes' => [], 'primary' => []];
				return $this->fakeTable($name);
			}
		);
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->fakeTable($name));

		/** @var SimpleMigrationStep $step */
		$step = new $class();
		$step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}//end runStep()

	/**
	 * A table mock that reads and writes the fake schema's state for one table.
	 *
	 * @param string $name The table.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject
	 */
	private function fakeTable(string $name) {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $this->tables[$name]['columns'], true));
		$table->method('hasIndex')->willReturnCallback(fn (string $index): bool => in_array($index, $this->tables[$name]['indexes'], true));
		$table->method('addColumn')->willReturnCallback(
			function (string $column) use ($name) {
				if (in_array($column, $this->tables[$name]['columns'], true) === true) {
					$this->duplicates[] = $name . '.' . $column;
				}

				$this->tables[$name]['columns'][] = $column;
				return $this->createColumnMock();
			}
		);
		$addIndex = function (?string $index) use ($name, $table) {
			if (in_array((string)$index, $this->tables[$name]['indexes'], true) === true) {
				$this->duplicates[] = $name . '.' . $index;
			}

			$this->tables[$name]['indexes'][] = (string)$index;
			return $table;
		};
		$table->method('addIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('addUniqueIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns) use ($name, $table) {
				$this->tables[$name]['primary'] = $columns;
				return $table;
			}
		);

		return $table;
	}//end fakeTable()
}//end class
