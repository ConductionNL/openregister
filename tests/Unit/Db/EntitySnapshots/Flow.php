<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
// Snapshot of OCA\OpenRegister\Db\Flow written from the code before its refactor; see EntitySnapshotGoldenTest.

return array (
  'fieldTypes' => 
  array (
    'id' => 'integer',
    'uuid' => 'string',
    'name' => 'string',
    'description' => 'string',
    'app' => 'string',
    'applicationSlug' => 'string',
    'enabled' => 'boolean',
    'version' => 'integer',
    'semver' => 'string',
    'semverSource' => 'string',
    'lifecycleStatus' => 'string',
    'trigger' => 'string',
    'triggerRegister' => 'string',
    'triggerSchema' => 'string',
    'cron' => 'string',
    'executionMode' => 'string',
    'nodes' => 'json',
    'edges' => 'json',
    'annotations' => 'json',
    'pins' => 'json',
    'limits' => 'json',
    'retentionDays' => 'integer',
    'auditEnabled' => 'boolean',
    'owner' => 'string',
    'sharedWith' => 'json',
    'sharedUsers' => 'string',
    'sharedGroups' => 'string',
    'credentialIdentity' => 'string',
    'organisation' => 'string',
    'notes' => 'string',
    'comment' => 'string',
    'created' => 'datetime',
    'updated' => 'datetime',
    'status' => 'string',
    'statusMessage' => 'string',
    'lastRunUuid' => 'string',
    'lastRunStatus' => 'string',
    'lastRunMessage' => 'string',
    'lastRunAt' => 'datetime',
  ),
  'empty' => 
  array (
    'id' => NULL,
    'uuid' => NULL,
    'name' => NULL,
    'description' => NULL,
    'app' => NULL,
    'applicationSlug' => NULL,
    'enabled' => false,
    'version' => 1,
    'semver' => NULL,
    'semverSource' => NULL,
    'lifecycleStatus' => 'draft',
    'trigger' => NULL,
    'triggerRegister' => NULL,
    'triggerSchema' => NULL,
    'cron' => NULL,
    'executionMode' => 'async',
    'nodes' => 
    array (
    ),
    'edges' => 
    array (
    ),
    'annotations' => 
    array (
    ),
    'pins' => 
    array (
    ),
    'limits' => 
    array (
    ),
    'retentionDays' => NULL,
    'auditEnabled' => NULL,
    'owner' => NULL,
    'sharedWith' => 
    array (
    ),
    'credentialIdentity' => 'runner',
    'organisation' => NULL,
    'notes' => NULL,
    'comment' => NULL,
    'created' => NULL,
    'updated' => NULL,
    'status' => NULL,
    'statusMessage' => NULL,
    'lastRunUuid' => NULL,
    'lastRunStatus' => NULL,
    'lastRunMessage' => NULL,
    'lastRunAt' => NULL,
  ),
  'filled' => 
  array (
    'id' => 'uuid-v',
    'uuid' => 'uuid-v',
    'name' => 'name-v',
    'description' => 'description-v',
    'app' => 'app-v',
    'applicationSlug' => 'applicationSlug-v',
    'enabled' => true,
    'version' => 7,
    'semver' => 'semver-v',
    'semverSource' => 'semverSource-v',
    'lifecycleStatus' => 'lifecycleStatus-v',
    'trigger' => 'trigger-v',
    'triggerRegister' => 'triggerRegister-v',
    'triggerSchema' => 'triggerSchema-v',
    'cron' => 'cron-v',
    'executionMode' => 'executionMode-v',
    'nodes' => 
    array (
      'k' => 'nodes',
    ),
    'edges' => 
    array (
      'k' => 'edges',
    ),
    'annotations' => 
    array (
      'k' => 'annotations',
    ),
    'pins' => 
    array (
      'k' => 'pins',
    ),
    'limits' => 
    array (
      'k' => 'limits',
    ),
    'retentionDays' => 13,
    'auditEnabled' => true,
    'owner' => 'owner-v',
    'sharedWith' => 
    array (
      'k' => 'sharedWith',
    ),
    'credentialIdentity' => 'credentialIdentity-v',
    'organisation' => 'organisation-v',
    'notes' => 'notes-v',
    'comment' => 'comment-v',
    'created' => '2026-01-02T03:04:05+00:00',
    'updated' => '2026-01-02T03:04:05+00:00',
    'status' => 'status-v',
    'statusMessage' => 'statusMessage-v',
    'lastRunUuid' => 'lastRunUuid-v',
    'lastRunStatus' => 'lastRunStatus-v',
    'lastRunMessage' => 'lastRunMessage-v',
    'lastRunAt' => '2026-01-02T03:04:05+00:00',
  ),
  'filledUpdated' => 
  array (
    0 => 'id',
    1 => 'uuid',
    2 => 'name',
    3 => 'description',
    4 => 'app',
    5 => 'applicationSlug',
    6 => 'enabled',
    7 => 'version',
    8 => 'semver',
    9 => 'semverSource',
    10 => 'lifecycleStatus',
    11 => 'trigger',
    12 => 'triggerRegister',
    13 => 'triggerSchema',
    14 => 'cron',
    15 => 'executionMode',
    16 => 'nodes',
    17 => 'edges',
    18 => 'annotations',
    19 => 'pins',
    20 => 'limits',
    21 => 'retentionDays',
    22 => 'auditEnabled',
    23 => 'owner',
    24 => 'sharedWith',
    25 => 'sharedUsers',
    26 => 'sharedGroups',
    27 => 'credentialIdentity',
    28 => 'organisation',
    29 => 'notes',
    30 => 'comment',
    31 => 'created',
    32 => 'updated',
    33 => 'status',
    34 => 'statusMessage',
    35 => 'lastRunUuid',
    36 => 'lastRunStatus',
    37 => 'lastRunMessage',
    38 => 'lastRunAt',
  ),
  'refused' => 
  array (
  ),
  'hydrated' => 'no hydrate',
  'hydratedBlank' => 'no hydrate',
);
