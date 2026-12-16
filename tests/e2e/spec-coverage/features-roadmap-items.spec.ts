import type { Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Roadmap tab DRAWS from the issues the proxy returns: the order of
 * the cards, the markdown body, the sanitiser, the label blocklist and the
 * label colours (openspec/specs/features-roadmap-menu/spec.md).
 *
 * The proxy (`/api/github/issues`) is stubbed with `page.route()`, so no test
 * here reaches github.com and every payload is exactly the one a scenario
 * names. Everything after the stub is the real app: the route, the view from
 * @conduction/nextcloud-vue, its markdown renderer and its DOMPurify config.
 *
 * Every test first proves the card it reads RENDERED (its title link is
 * visible) before asserting what is absent from it, so an absence-shaped
 * THEN cannot pass on a page that never mounted.
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

/** The roadmap proxy the tab calls (with or without the /v1 prefix). */
const ROADMAP_API = /\/apps\/openregister\/api\/(v1\/)?github\/issues(\?|$)/

interface StubIssue {
	number: number
	title: string
	body?: string
	plusOne?: number
	labels?: Array<{ name: string; color?: string }>
}

/**
 * One issue in the proxy's response shape. `total_count` equals the +1
 * count: the scenarios are written in +1 reactions and the payload carries
 * no other reaction, as a fresh feature request on the forge does.
 *
 * @param issue The fields a scenario cares about.
 */
function issue(issue: StubIssue): Record<string, unknown> {
	const plusOne = issue.plusOne ?? 0
	return {
		number: issue.number,
		title: issue.title,
		body: issue.body ?? '',
		html_url: `https://github.com/ConductionNL/openregister/issues/${issue.number}`,
		user: { login: 'e2e-requester', avatar_url: '' },
		reactions: { total_count: plusOne, '+1': plusOne },
		created_at: '2026-11-01T10:00:00Z',
		updated_at: '2026-11-01T10:00:00Z',
		labels: issue.labels ?? [{ name: 'enhancement', color: 'a2eeef' }],
	}
}

/**
 * Stub the proxy with these issues, open the route and switch to the
 * Roadmap tab; resolves once the first card is on screen.
 *
 * @param page The page.
 * @param issues The issues the proxy answers with.
 */
async function openRoadmapWith(page: Page, issues: StubIssue[]): Promise<void> {
	await page.route(ROADMAP_API, async (route) => {
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ items: issues.map(issue) }),
		})
	})
	await page.goto('/index.php/apps/openregister/features-roadmap', {
		waitUntil: 'domcontentloaded',
	})
	await page
		.locator('.cn-features-and-roadmap-view')
		.waitFor({ state: 'visible', timeout: 30_000 })
	await page.getByRole('button', { name: /Show roadmap/i }).click()
	await expect(page.locator('.cn-roadmap-item').first()).toBeVisible({
		timeout: 20_000,
	})
}

/**
 * The card of one issue, found by its title link.
 *
 * @param page The page.
 * @param title The issue title.
 */
function card(page: Page, title: string) {
	return page.locator('.cn-roadmap-item', {
		has: page.locator('.cn-roadmap-item__title-link', { hasText: title }),
	})
}

test.describe('features-roadmap — what the roadmap tab draws', () => {
	test.use({ storageState: STORAGE_STATE })

	/**
	 * @e2e features-roadmap-menu::highest-reaction-issue-renders-first
	 */
	test('the most-reacted issue renders first, each card showing its count', async ({
		page,
	}) => {
		await openRoadmapWith(page, [
			{ number: 9101, title: 'E2E seven reactions', plusOne: 7 },
			{ number: 9102, title: 'E2E fifteen reactions', plusOne: 15 },
			{ number: 9103, title: 'E2E three reactions', plusOne: 3 },
		])

		await expect(page.locator('.cn-roadmap-item__title-link')).toHaveText([
			'E2E fifteen reactions',
			'E2E seven reactions',
			'E2E three reactions',
		])
		await expect(page.locator('.cn-roadmap-item__reactions')).toHaveText([
			'15',
			'7',
			'3',
		])
	})

	/**
	 * @e2e features-roadmap-menu::markdown-body-renders-as-formatted-html
	 */
	test('a markdown body renders as bold, italic and a two-item list', async ({
		page,
	}) => {
		const title = 'E2E markdown body'
		await openRoadmapWith(page, [
			{
				number: 9111,
				title,
				body: '**bold** and *italic*\n\n- item one\n- item two',
			},
		])

		const body = card(page, title).locator('.cn-roadmap-item__body')
		await expect(body.locator('strong')).toHaveText('bold')
		await expect(body.locator('em')).toHaveText('italic')
		await expect(body.locator('ul > li')).toHaveText(['item one', 'item two'])
		// The markup is rendered, not shown as source.
		await expect(body).not.toContainText('**bold**')
	})

	/**
	 * @e2e features-roadmap-menu::xss-in-body-is-stripped
	 */
	test('a script and an onerror handler in a body are stripped', async ({
		page,
	}) => {
		const title = 'E2E hostile body'
		const dialogs: string[] = []
		page.on('dialog', async (dialog) => {
			dialogs.push(dialog.message())
			await dialog.dismiss()
		})

		await openRoadmapWith(page, [
			{
				number: 9121,
				title,
				body: "<script>alert('x')</script><img src=x onerror=alert(1)>\n\nvisible text",
			},
		])

		const item = card(page, title)
		await expect(item).toBeVisible()
		await expect(item.locator('script')).toHaveCount(0)
		await expect(item.locator('[onerror]')).toHaveCount(0)
		// The rest of the body still renders: the sanitiser removed the attack,
		// not the whole body.
		await expect(item.locator('.cn-roadmap-item__body')).toContainText(
			'visible text',
		)
		expect(dialogs, 'a script in the issue body ran').toHaveLength(0)
	})

	/**
	 * @e2e features-roadmap-menu::pipeline-labels-are-hidden
	 */
	test('pipeline labels are filtered out of the label chips', async ({ page }) => {
		const title = 'E2E labelled issue'
		await openRoadmapWith(page, [
			{
				number: 9131,
				title,
				labels: [
					{ name: 'enhancement', color: 'a2eeef' },
					{ name: 'build:running', color: 'ededed' },
					{ name: 'ready-for-code-review', color: 'ededed' },
					{ name: 'accessibility', color: '0e8a16' },
				],
			},
		])

		await expect(
			card(page, title).locator('.cn-roadmap-item__label-chip'),
		).toHaveText(['enhancement', 'accessibility'])
	})

	/**
	 * @e2e features-roadmap-menu::label-retains-its-github-color
	 */
	test('a label chip keeps its GitHub colour', async ({ page }) => {
		const title = 'E2E coloured label'
		await openRoadmapWith(page, [
			{
				number: 9141,
				title,
				labels: [{ name: 'enhancement', color: 'a2eeef' }],
			},
		])

		const chip = card(page, title).locator('.cn-roadmap-item__label-chip', {
			hasText: 'enhancement',
		})
		await expect(chip).toBeVisible()
		// #a2eeef is rgb(162, 238, 239).
		await expect(chip).toHaveCSS('background-color', 'rgb(162, 238, 239)')
	})

	/**
	 * A relative image in a body renders verbatim. This is also the control
	 * for the two stripping tests below: the same card, renderer and policy
	 * keep an `<img>` when its source is relative, so their zero counts are
	 * the policy at work and not a body that never rendered images.
	 *
	 * @e2e features-roadmap-menu::relative-image-is-permitted
	 */
	test('a relative image in a body renders verbatim', async ({ page }) => {
		const title = 'E2E relative image'
		await openRoadmapWith(page, [
			{
				number: 9153,
				title,
				body: 'before <img src="./assets/diagram.png" alt="diagram"> after',
			},
		])

		const body = card(page, title).locator('.cn-roadmap-item__body')
		await expect(body).toContainText('before')
		const kept = body.locator('img')
		await expect(kept).toHaveCount(1)
		await expect(kept).toHaveAttribute('src', './assets/diagram.png')
		await expect(kept).toHaveAttribute('alt', 'diagram')
	})

	/**
	 * An external tracking pixel never reaches the DOM (and so never loads):
	 * the body around it renders, the `<img>` does not. Red on
	 * nextcloud-vue 2.312.0-dev.43 (the image rendered), green from dev.66
	 * (nextcloud-vue#3209, roadmapImagePolicy).
	 *
	 * @e2e features-roadmap-menu::external-image-is-stripped
	 */
	test('an external image in a body is stripped and never requested', async ({
		page,
	}) => {
		const title = 'E2E external image'
		const pixelRequests: string[] = []
		page.on('request', (request) => {
			if (request.url().includes('tracker.example')) {
				pixelRequests.push(request.url())
			}
		})
		await openRoadmapWith(page, [
			{
				number: 9151,
				title,
				body: 'before <img src="https://tracker.example/pixel.gif" alt="pixel"> after',
			},
		])

		const body = card(page, title).locator('.cn-roadmap-item__body')
		await expect(body).toContainText('before')
		await expect(body).toContainText('after')
		await expect(body.locator('img')).toHaveCount(0)
		await expect(
			card(page, title).locator('img[src*="tracker.example"]'),
		).toHaveCount(0)
		expect(pixelRequests, 'the tracking pixel was requested').toHaveLength(0)
	})

	/**
	 * An inline `data:` image is removed as a whole element, not left behind
	 * as an empty `<img>` without its source (what dev.43 rendered).
	 *
	 * @e2e features-roadmap-menu::data-url-image-is-stripped
	 */
	test('a data: URL image in a body is stripped', async ({ page }) => {
		const title = 'E2E data image'
		await openRoadmapWith(page, [
			{
				number: 9152,
				title,
				body: 'before <img src="data:image/png;base64,iVBORw0KGgo=" alt="inline"> after',
			},
		])

		const body = card(page, title).locator('.cn-roadmap-item__body')
		await expect(body).toContainText('before')
		await expect(body).toContainText('after')
		await expect(body.locator('img')).toHaveCount(0)
	})
})
