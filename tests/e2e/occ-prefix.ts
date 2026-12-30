/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the e2e specs reach occ on the instance under test.
 *
 * Specs that run a queued background job (reports, recomputes, flow workers,
 * bulk jobs, the audit seal) need occ. Locally the run names it: `OR_OCC` (a
 * command prefix such as `php /srv/nc/occ`) or `NC_CONTAINER` (docker exec as
 * www-data). The shared Code Quality workflow sets neither, so those specs
 * skipped on every CI run. On GitHub Actions the server is checked out at
 * `$GITHUB_WORKSPACE/server` and served by `php -S` as the runner user (the
 * seed script runs `php occ` there too), so that occ is the one to use.
 */

import { existsSync } from 'fs'
import { join } from 'path'

/**
 * The occ command prefix for the instance under test, or null when none is reachable.
 *
 * @param options.container Also accept `NC_CONTAINER` (docker exec as www-data)
 * @return {string|null} A prefix to which occ arguments are appended
 */
export function occPrefix(options: { container?: boolean } = {}): string | null {
	if (process.env.OR_OCC) {
		return process.env.OR_OCC
	}
	if (options.container !== false && process.env.NC_CONTAINER) {
		return `docker exec -u www-data ${process.env.NC_CONTAINER} php occ`
	}
	const workspace =
		process.env.GITHUB_ACTIONS === 'true'
			? process.env.GITHUB_WORKSPACE
			: undefined
	if (workspace) {
		const occ = join(workspace, 'server', 'occ')
		if (existsSync(occ)) {
			return `php '${occ}'`
		}
	}
	return null
}
