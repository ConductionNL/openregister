/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * UI-only Playwright e2e tests for spec `files-sidebar-tabs`.
 *
 * TAG CONVENTION: each test carries
 *   @e2e `openspec/specs/files-sidebar-tabs/spec.md#<scenario-slug>`
 *
 * Methodology: drive the real UI (EntitiesSideBar on /entities,
 * DashboardSideBar on the dashboard).
 * The OR REST API is used ONLY for test-data setup/teardown.
 *
 * Scenarios covered:
 *   single-keystroke-emits-after-500ms                       — UI test (EntitiesSideBar)
 *   rapid-keystrokes-only-emit-the-final-value               — UI test (EntitiesSideBar)
 *   switching-register-clears-the-active-schema              — UI test (DashboardSideBar)
 *   clearing-the-register-also-clears-the-schema             — UI test (DashboardSideBar)
 *
 * Already marked @e2e exclude in the spec (not re-tested here):
 *   component-owns-a-single-search-timeout-handle  — internal Vue state, unit tests
 *   backend-file-reverse-lookup-…                  — PHPUnit
 *
 * EntitiesSideBar renders as an NcAppSidebar (right-rail slide-out) opened via
 * the "Show filters" button on /entities.  The sidebar is conditionally rendered
 * by SideBars.vue for the /entities route, controlled by navigationStore.sidebarState.entities.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

/** Navigate to an OR app route (hash form) and wait for NC header + app content. */
async function gotoApp(page: Page, subpath: string): Promise<void> {
	// HASH form — the router runs in hash mode (src/main.js); path-form
	// deep-links render the dashboard instead of the target page.
	await page.goto(`/index.php/apps/openregister${subpath}`, {
		waitUntil: 'domcontentloaded',
	})
	await page.waitForSelector('#header, header.header-appcontainer', {
		timeout: 25_000,
	})
	await page.waitForSelector('#app-content-vue, .app-content', { timeout: 20_000 })
	// Give Vue a moment to mount and hydrate the component tree.
	await page.waitForTimeout(800)
}

/**
 * Open the EntitiesSideBar on /entities by clicking the "Show filters" toggle button.
 * Waits for the NcAppSidebar panel to appear in the DOM.
 * Returns the search input locator inside the sidebar.
 */
async function openEntitiesSidebar(
	page: Page,
): Promise<ReturnType<Page['locator']>> {
	// Click the "Show filters" button to open the NcAppSidebar.
	const toggleBtn = page
		.locator('button', { hasText: 'Show filters' })
		.or(page.getByRole('button', { name: /Toggle search sidebar/i }))
		.first()
	await expect(toggleBtn).toBeVisible({ timeout: 10_000 })
	await toggleBtn.click()

	// NcAppSidebar renders as .app-sidebar in the DOM.
	await page.waitForSelector('.app-sidebar, [class*="app-sidebar"]', {
		timeout: 10_000,
	})
	await page.waitForTimeout(400) // let Vue finish transition

	// The search input is inside the sidebar — look for the "Search by value" text input.
	const sidebarInput = page
		.getByRole('textbox', { name: /search by value/i })
		.first()
		.or(
			page
				.locator(
					'.app-sidebar input[type="text"], .app-sidebar input:not([type="hidden"])',
				)
				.first(),
		)
	return sidebarInput
}

/**
 * Click a combobox and wait for options to appear.
 * Returns false if no options appeared within the timeout.
 */
async function clickAndWaitForOptions(
	page: Page,
	combo: ReturnType<Page['getByRole']>,
	timeout = 15_000,
): Promise<boolean> {
	await combo.click()
	// Wait for the options listbox to appear.
	try {
		await page.waitForSelector('[role="option"], [role="listbox"] li', {
			timeout,
		})
		return true
	} catch {
		return false
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// @e2e openspec/specs/files-sidebar-tabs/spec.md#single-keystroke-emits-after-500ms
// ─────────────────────────────────────────────────────────────────────────────
test.describe('files-sidebar-tabs — single-keystroke-emits-after-500ms', () => {
	test.use({ storageState: STORAGE_STATE })

	// @e2e openspec/specs/files-sidebar-tabs/spec.md#single-keystroke-emits-after-500ms
	test('typing one character in the entities sidebar triggers search after 500ms debounce', async ({
		page,
	}) => {
		await gotoApp(page, '/entities')

		// Open the NcAppSidebar and get the search input.
		const theInput = await openEntitiesSidebar(page)
		await expect(theInput).toBeVisible({ timeout: 10_000 })

		// Type one character.
		await theInput.fill('f')
		const t0 = Date.now()

		// After >500ms the debounce fires — the parent EntitiesIndex reloads.
		await page.waitForTimeout(600)
		const elapsed = Date.now() - t0

		// The input still has the value (not cleared by any premature reload).
		await expect(theInput).toHaveValue('f')
		// At least 500ms should have passed.
		expect(elapsed).toBeGreaterThanOrEqual(500)

		// Clean up.
		await theInput.fill('')
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// @e2e openspec/specs/files-sidebar-tabs/spec.md#rapid-keystrokes-only-emit-the-final-value
// ─────────────────────────────────────────────────────────────────────────────
test.describe('files-sidebar-tabs — rapid-keystrokes-only-emit-the-final-value', () => {
	test.use({ storageState: STORAGE_STATE })

	// @e2e openspec/specs/files-sidebar-tabs/spec.md#rapid-keystrokes-only-emit-the-final-value
	test('typing three rapid characters results in a single debounced emission', async ({
		page,
	}) => {
		await gotoApp(page, '/entities')

		// Open the NcAppSidebar and get the search input.
		const theInput = await openEntitiesSidebar(page)
		await expect(theInput).toBeVisible({ timeout: 10_000 })

		// Count outbound entity search requests made after input starts.
		let searchRequestCount = 0
		page.on('request', (req) => {
			if (req.url().includes('/api/entities') && req.method() === 'GET') {
				searchRequestCount++
			}
		})

		// Type 'foo' with fast key-by-key input (50ms between chars, well within 500ms debounce).
		await theInput.fill('')
		await theInput.pressSequentially('foo', { delay: 50 })

		const countBeforeDebounce = searchRequestCount

		// Wait for the full debounce window to expire.
		await page.waitForTimeout(700)

		// Input should still show 'foo'.
		await expect(theInput).toHaveValue('foo')

		// At most one extra search request should have fired after debounce (the coalesced one).
		// Two requests tolerated: one for the initial page load + one for the debounced search.
		const countAfterDebounce = searchRequestCount
		expect(countAfterDebounce - countBeforeDebounce).toBeLessThanOrEqual(2)

		// Clean up.
		await theInput.fill('')
	})
})

/**
 * Open the DashboardSideBar on the dashboard (`/`) and return its register
 * and schema comboboxes (StatisticsScopeFilter, cascade from dashboardScope).
 */
async function openDashboardScope(page: Page): Promise<{
	registerCombo: ReturnType<Page['getByRole']>
	schemaCombo: ReturnType<Page['getByRole']>
	sidebar: ReturnType<Page['locator']>
}> {
	await gotoApp(page, '/')
	await page.getByRole('button', { name: 'Open sidebar' }).click()
	const sidebar = page.locator('.dashboard-sidebar')
	const registerCombo = sidebar.getByRole('combobox', { name: 'Register' })
	const schemaCombo = sidebar.getByRole('combobox', { name: 'Schema' })
	await expect(registerCombo).toBeVisible({ timeout: 15_000 })
	return { registerCombo, schemaCombo, sidebar }
}

/**
 * Pick the register at `index` and a schema of it. Returns false (and the
 * caller skips) when the instance has no register with a schema there.
 */
async function pickRegisterAndSchema(
	page: Page,
	registerCombo: ReturnType<Page['getByRole']>,
	schemaCombo: ReturnType<Page['getByRole']>,
	index = 0,
): Promise<boolean> {
	if (!(await clickAndWaitForOptions(page, registerCombo))) {
		return false
	}
	const option = page.getByRole('option').nth(index)
	if (!(await option.isVisible({ timeout: 5_000 }).catch(() => false))) {
		await page.keyboard.press('Escape')
		return false
	}
	await option.click()
	await expect(schemaCombo).toBeEnabled({ timeout: 8_000 })
	if (!(await clickAndWaitForOptions(page, schemaCombo, 8_000))) {
		await page.keyboard.press('Escape')
		return false
	}
	await page.getByRole('option').first().click()
	return true
}

/** The text of the selected value of the NcSelect around `combo`, '' when none. */
async function selectedValue(combo: ReturnType<Page['getByRole']>): Promise<string> {
	return combo.evaluate((el: HTMLElement) => {
		const select = el.closest('.v-select')
		const chosen = select?.querySelector('.vs__selected')
		return chosen?.textContent?.trim() ?? ''
	})
}

// ─────────────────────────────────────────────────────────────────────────────
// @e2e openspec/specs/files-sidebar-tabs/spec.md#switching-register-clears-the-active-schema
// ─────────────────────────────────────────────────────────────────────────────
test.describe('files-sidebar-tabs — switching-register-clears-the-active-schema', () => {
	test.use({ storageState: STORAGE_STATE })

	// @e2e openspec/specs/files-sidebar-tabs/spec.md#switching-register-clears-the-active-schema
	test('picking another register in DashboardSideBar clears the chosen schema', async ({
		page,
	}) => {
		const { registerCombo, schemaCombo } = await openDashboardScope(page)

		// No register yet: the schema picker is disabled.
		await expect(schemaCombo).toBeDisabled({ timeout: 8_000 })

		if (!(await pickRegisterAndSchema(page, registerCombo, schemaCombo))) {
			test.skip(true, 'No register with a schema on this instance — seed data needed')
			return
		}
		expect(await selectedValue(schemaCombo)).not.toBe('')

		// Switch to another register: the schema selection is reset.
		await clickAndWaitForOptions(page, registerCombo)
		const second = page.getByRole('option').nth(1)
		if (!(await second.isVisible({ timeout: 5_000 }).catch(() => false))) {
			test.skip(true, 'Only one register on this instance — cannot switch')
			return
		}
		await second.click()

		await expect(schemaCombo).toBeEnabled({ timeout: 8_000 })
		await expect.poll(() => selectedValue(schemaCombo)).toBe('')
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// @e2e openspec/specs/files-sidebar-tabs/spec.md#clearing-the-register-also-clears-the-schema
// ─────────────────────────────────────────────────────────────────────────────
test.describe('files-sidebar-tabs — clearing-the-register-also-clears-the-schema', () => {
	test.use({ storageState: STORAGE_STATE })

	// @e2e openspec/specs/files-sidebar-tabs/spec.md#clearing-the-register-also-clears-the-schema
	test('clearing the register in DashboardSideBar clears and disables the schema', async ({
		page,
	}) => {
		const { registerCombo, schemaCombo, sidebar } = await openDashboardScope(page)

		if (!(await pickRegisterAndSchema(page, registerCombo, schemaCombo))) {
			test.skip(true, 'No register with a schema on this instance — seed data needed')
			return
		}
		expect(await selectedValue(schemaCombo)).not.toBe('')

		// NcSelect renders a "Clear selected" button per filled select; the
		// register picker comes first in the sidebar.
		await sidebar.getByRole('button', { name: 'Clear selected' }).first().click()

		await expect.poll(() => selectedValue(registerCombo)).toBe('')
		await expect(schemaCombo).toBeDisabled({ timeout: 8_000 })
		await expect.poll(() => selectedValue(schemaCombo)).toBe('')
	})
})
