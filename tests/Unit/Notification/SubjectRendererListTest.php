<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the notifier's renderer list (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

use OCA\OpenRegister\Notification\AccessSubjectRenderer;
use OCA\OpenRegister\Notification\ArchivalSubjectRenderer;
use OCA\OpenRegister\Notification\DelegationConsentRenderer;
use OCA\OpenRegister\Notification\FlowSubjectRenderer;
use OCA\OpenRegister\Notification\ObservabilitySubjectRenderer;
use OCA\OpenRegister\Notification\ReportSubjectRenderer;
use OCA\OpenRegister\Notification\SchemaChangeSubjectRenderer;
use OCA\OpenRegister\Notification\SubjectRendererList;
use OCA\OpenRegister\Notification\WorkSubjectRenderer;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The notifier asks the subject renderers in a fixed order; the list is that order.
 */
class SubjectRendererListTest extends TestCase {

	/**
	 * All eight renderers, in the order the notifier asks them, each a fresh instance per call.
	 *
	 * @return void
	 */
	public function testAllRenderersInOrder(): void {
		$list = new SubjectRendererList(
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class),
			userManager: $this->createMock(originalClassName: IUserManager::class)
		);

		$renderers = $list->all();

		$this->assertSame(
			expected: [
				ArchivalSubjectRenderer::class,
				ReportSubjectRenderer::class,
				WorkSubjectRenderer::class,
				AccessSubjectRenderer::class,
				DelegationConsentRenderer::class,
				SchemaChangeSubjectRenderer::class,
				ObservabilitySubjectRenderer::class,
				FlowSubjectRenderer::class,
			],
			actual: array_map(static fn (object $renderer): string => $renderer::class, $renderers)
		);
		$this->assertNotSame(expected: $renderers[0], actual: $list->all()[0]);
	}//end testAllRenderersInOrder()

	/**
	 * The list is built without a user manager too.
	 *
	 * @return void
	 */
	public function testAllWithoutAUserManager(): void {
		$list = new SubjectRendererList(urlGenerator: $this->createMock(originalClassName: IURLGenerator::class), userManager: null);

		$this->assertCount(expectedCount: 8, haystack: $list->all());
	}//end testAllWithoutAUserManager()
}//end class
