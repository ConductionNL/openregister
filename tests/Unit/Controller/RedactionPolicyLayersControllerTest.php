<?php

/**
 * GET /api/redaction-policy/layers: the shipped base layer and the organisation's layer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RedactionPolicyLayersController;
use OCA\OpenRegister\Kernel\Contracts\BasePatternSetInterface;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\PolicyLayers;
use OCA\OpenRegister\Service\RedactionPolicy\TermRuleSourceInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The layer report answers 200; an unreadable policy answers 503 and is logged.
 */
#[CoversClass(\OCA\OpenRegister\Controller\RedactionPolicyLayersController::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyLayers::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RedactionPolicyLayersControllerTest extends TestCase {

	/**
	 * The term rules source.
	 *
	 * @var TermRuleSourceInterface&MockObject
	 */
	private TermRuleSourceInterface&MockObject $termRules;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller under test, over a real PolicyLayers.
	 *
	 * @var RedactionPolicyLayersController
	 */
	private RedactionPolicyLayersController $controller;

	/**
	 * Build the controller over one base pattern set and two pattern objects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->termRules = $this->createMock(TermRuleSourceInterface::class);
		$patterns        = $this->createMock(DetectionPatternSourceInterface::class);
		$patternSet      = $this->createMock(BasePatternSetInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);

		$patterns->method('detectionPatternObjects')->willReturn(
			[
				['slug' => 'bsn', 'layer' => 'base'],
				['slug' => 'local-bsn', 'overrides' => 'bsn', 'active' => false],
			]
		);
		$patternSet->method('basePatternSet')->willReturn(['name' => 'nl', 'version' => '3']);

		$this->controller = new RedactionPolicyLayersController(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			layers: new PolicyLayers(termRules: $this->termRules, patterns: $patterns, patternSet: $patternSet),
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * The report counts each layer and names the base rules a local override switches off.
	 *
	 * @return void
	 */
	public function testIndexAnswersTheTwoLayers(): void {
		$this->termRules->method('termRuleObjects')->willReturn([['slug' => 'name', 'layer' => 'base']]);

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			[
				'base'  => ['patternSet' => ['name' => 'nl', 'version' => '3'], 'termRules' => 1, 'patterns' => 1],
				'local' => ['termRules' => 0, 'patterns' => 1, 'switchedOff' => ['bsn']],
			],
			$response->getData()
		);
	}//end testIndexAnswersTheTwoLayers()

	/**
	 * A policy source that fails answers 503 policy_unreadable and logs the failure.
	 *
	 * @return void
	 */
	public function testAnUnreadablePolicyAnswers503(): void {
		$failure = new RuntimeException('register missing');
		$this->termRules->method('termRuleObjects')->willThrowException($failure);
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('could not be read'), ['exception' => $failure]);

		$response = $this->controller->index();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('policy_unreadable', $response->getData()['error']);
	}//end testAnUnreadablePolicyAnswers503()
}//end class
