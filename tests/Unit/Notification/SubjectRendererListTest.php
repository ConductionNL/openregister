<?php

/**
 * The renderers SubjectRenderers asks, one per family of subjects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notification\FlowSubjectRenderer;
use OCA\OpenRegister\Notification\SubjectRenderer;
use OCA\OpenRegister\Notification\SubjectRendererList;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notification\SubjectRendererList::class)]
#[UsesClass(\OCA\OpenRegister\Notification\DisplayNames::class)]
#[UsesClass(\OCA\OpenRegister\Notification\ArchivalSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\ReportSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\WorkSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\AccessSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\DelegationConsentRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\SchemaChangeSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\ObservabilitySubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\FlowSubjectRenderer::class)]
final class SubjectRendererListTest extends TestCase {

	public function testEveryFamilyHasOneRendererAndFlowsComeLast(): void {
		$renderers = (new SubjectRendererList(urlGenerator: $this->createMock(IURLGenerator::class), userManager: null))->all();

		$this->assertCount(8, $renderers);
		$this->assertContainsOnlyInstancesOf(SubjectRenderer::class, $renderers);
		$this->assertInstanceOf(FlowSubjectRenderer::class, $renderers[7]);
		$this->assertCount(8, array_unique(array_map('get_class', $renderers)));
	}//end testEveryFamilyHasOneRendererAndFlowsComeLast()
}//end class
