import type { TAuditTrail } from './auditTrail.types'

/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 */
import { AuditTrail } from './auditTrail'

/**
 * The four sample audit trail entries, one each for a read, an update, a create and a delete.
 */
const AUDIT_TRAIL_FIXTURES: readonly TAuditTrail[] = [
	{
		id: 4901,
		uuid: '7a8996f3-9d61-4f5b-94bb-7fb13cf77d02',
		schema: 22,
		register: 4,
		object: 389,
		objectUuid: null,
		registerUuid: null,
		schemaUuid: null,
		action: 'read',
		changed: [],
		user: 'System',
		userName: 'System',
		session: '',
		request: '4jGyX42HTpd2evVWajKo',
		ipAddress: '',
		version: null,
		created: '2025-05-29T05:35:12+00:00',
		organisationId: null,
		organisationIdType: null,
		processingActivityId: null,
		processingActivityUrl: null,
		processingId: null,
		confidentiality: null,
		retentionPeriod: null,
		size: 1687,
	},
	{
		id: 4883,
		uuid: '37d2fa6c-f766-4f3c-9737-4c080c0523ec',
		schema: 22,
		register: 4,
		object: 388,
		objectUuid: null,
		registerUuid: null,
		schemaUuid: null,
		action: 'update',
		changed: {
			'@self': {
				old: {
					id: '578ac900-b191-4668-9fcf-6a12b297b3a1',
					uri: 'http://nextcloud.local/index.php/apps/openregister/api/v1/objects/woo/woo_verzoeken_en_besluiten/578ac900-b191-4668-9fcf-6a12b297b3a1',
					version: '0.0.1',
					register: '4',
					schema: '22',
					updated: '2025-05-28T10:35:13+00:00',
					created: '2025-05-28T09:42:18+00:00',
				},
				new: {
					id: '578ac900-b191-4668-9fcf-6a12b297b3a1',
					uri: 'http://nextcloud.local/index.php/apps/openregister/api/v1/objects/woo/woo_verzoeken_en_besluiten/578ac900-b191-4668-9fcf-6a12b297b3a1',
					version: '0.0.1',
					register: '4',
					schema: '22',
					updated: '2025-05-29T05:35:11+00:00',
					created: '2025-05-28T09:42:18+00:00',
				},
			},
		},
		user: 'System',
		userName: 'System',
		session: '',
		request: '4jGyX42HTpd2evVWajKo',
		ipAddress: '',
		version: null,
		created: '2025-05-29T05:35:11+00:00',
		organisationId: null,
		organisationIdType: null,
		processingActivityId: null,
		processingActivityUrl: null,
		processingId: null,
		confidentiality: null,
		retentionPeriod: null,
		size: 1442,
	},
	{
		id: 4884,
		uuid: '4af51080-3bbc-406a-b7fc-0991dfcb858e',
		schema: 22,
		register: 4,
		object: 389,
		objectUuid: null,
		registerUuid: null,
		schemaUuid: null,
		action: 'create',
		changed: [],
		user: 'admin',
		userName: 'Administrator',
		session: 'sess_123456',
		request: '5kHzY53ITqe3fwXWbkLp',
		ipAddress: '192.168.1.100',
		version: null,
		created: '2025-05-29T04:20:15+00:00',
		organisationId: null,
		organisationIdType: null,
		processingActivityId: null,
		processingActivityUrl: null,
		processingId: null,
		confidentiality: null,
		retentionPeriod: null,
		size: 1634,
	},
	{
		id: 4885,
		uuid: '6e96862a-93dc-43e9-8316-0b2a09664fc6',
		schema: 21,
		register: 4,
		object: 390,
		objectUuid: null,
		registerUuid: null,
		schemaUuid: null,
		action: 'delete',
		changed: {
			'@self': {
				old: {
					id: 'f90ca1bb-852f-4ec4-9915-b0ba8f006bfd',
					deleted: null,
				},
				new: {
					id: 'f90ca1bb-852f-4ec4-9915-b0ba8f006bfd',
					deleted: '2025-05-29T05:35:11+00:00',
				},
			},
		},
		user: 'user1',
		userName: 'User One',
		session: 'sess_789012',
		request: '6mIaZ64JUrf4gxYXclMq',
		ipAddress: '192.168.1.101',
		version: null,
		created: '2025-05-29T03:15:22+00:00',
		organisationId: null,
		organisationIdType: null,
		processingActivityId: null,
		processingActivityUrl: null,
		processingId: null,
		confidentiality: null,
		retentionPeriod: null,
		size: 3713,
	},
]

/**
 * Fresh deep copies of the sample audit trail entries, so a test that changes one does not change the next test's data.
 */
export function mockAuditTrailData(): TAuditTrail[] {
	return AUDIT_TRAIL_FIXTURES.map((item) => JSON.parse(JSON.stringify(item)))
}

/**
 * The sample audit trail entries as AuditTrail entities.
 *
 * @param data The entries to wrap; fresh copies of the samples by default.
 */
export function mockAuditTrail(
	data: TAuditTrail[] = mockAuditTrailData(),
): TAuditTrail[] {
	return data.map((item) => new AuditTrail(item))
}
