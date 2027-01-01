import type { TDatabase } from './database.types'

import { Database } from './database'

/**
 * The three sample databases the fixtures are built from: MySQL, PostgreSQL and MongoDB.
 */
const DATABASE_FIXTURES: readonly TDatabase[] = [
	{
		id: 'db1-a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		name: 'Main MySQL Database',
		url: 'mysql://user:password@localhost:3306/main_db',
		tablePrefix: 'myorganisation_',
	},
	{
		id: 'db2-a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		name: 'Analytics PostgreSQL Database',
		url: 'postgresql://analytics_user:securepass456@analytics.example.com:5432/analytics_db?sslmode=require',
		tablePrefix: 'analytics_',
	},
	{
		id: 'db3-a1e5-b54d-43ad-abd1-4b5bff5fcd3f',
		name: 'MongoDB Database',
		url: 'mongodb://user:pass@mongo.example.com:27017/mydb',
		tablePrefix: '',
	},
]

/**
 * Fresh copies of the sample databases, so a test that changes one does not change the next test's data.
 */
export function mockDatabaseData(): TDatabase[] {
	return DATABASE_FIXTURES.map((item) => ({ ...item }))
}

/**
 * The sample databases as Database entities.
 *
 * @param data The databases to wrap; fresh copies of the samples by default.
 */
export function mockDatabase(data: TDatabase[] = mockDatabaseData()): TDatabase[] {
	return data.map((item) => new Database(item))
}
