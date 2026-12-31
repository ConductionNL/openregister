<?php

/**
 * Tests for ImportSurveyRegister: the surveys register and its four schemas land on upgrade.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-001-a-survey-is-its-own-object-with-its-own-questions
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\AbstractRegisterImportStep;
use OCA\OpenRegister\Repair\ImportSurveyRegister;
use OCA\OpenRegister\Repair\RegisterDescriptorImport;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Tests\Support\AppImportArgs;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ImportSurveyRegister::class)]
#[CoversClass(AbstractRegisterImportStep::class)]
#[CoversClass(RegisterDescriptorImport::class)]
#[UsesClass(\OCA\OpenRegister\Repair\DescriptorVersion::class)]
final class ImportSurveyRegisterTest extends TestCase {

	/**
	 * The step over the shipped descriptor, with the given configuration service.
	 *
	 * @param ConfigurationService $configurationService The configuration service.
	 * @param LoggerInterface|null $logger               The logger.
	 *
	 * @return ImportSurveyRegister
	 */
	private function step(ConfigurationService $configurationService, ?LoggerInterface $logger = null): ImportSurveyRegister {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->with('openregister')->willReturn((string)realpath(__DIR__.'/../../..'));

		return new ImportSurveyRegister(
			import: new RegisterDescriptorImport(
				configurationService: $configurationService,
				appManager: $appManager,
				logger: ($logger ?? $this->createMock(LoggerInterface::class))
			)
		);
	}//end step()

	public function testTheShippedDescriptorImportsTheSurveysRegisterAndItsFourSchemas(): void {
		$configurationService = $this->createMock(ConfigurationService::class);
		$seen                 = null;
		$configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching(
				$this->equalTo('openregister'),
				$this->callback(
					static function (array $data) use (&$seen): bool {
						$seen = $data;
						return true;
					}
				),
				$this->equalTo('1.0.0'),
				$this->equalTo(false)
			));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('Survey register imported'));
		$output->expects($this->never())->method('warning');

		$step = $this->step(configurationService: $configurationService);
		$step->run($output);

		$schemas = ['survey', 'surveyQuestion', 'surveyInvitation', 'surveyAnswerSet'];
		$this->assertSame($schemas, $seen['components']['registers']['surveys']['schemas']);
		$this->assertSame($schemas, array_keys($seen['components']['schemas']));
		$this->assertSame(['survey', 'text', 'kind'], $seen['components']['schemas']['surveyQuestion']['required']);
		$this->assertSame(['survey', 'surveyVersion'], $seen['components']['schemas']['surveyAnswerSet']['required']);
		$this->assertStringContainsString('survey register', $step->getName());
	}//end testTheShippedDescriptorImportsTheSurveysRegisterAndItsFourSchemas()

	public function testAFailedImportIsAWarningNotAnAbortedUpgrade(): void {
		$configurationService = $this->createMock(ConfigurationService::class);
		$configurationService->method('importApp')->willThrowException(new RuntimeException('schema clash'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[ImportSurveyRegister] import failed: schema clash');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->once())->method('warning')->with('Survey register import skipped: schema clash');

		$this->step(configurationService: $configurationService, logger: $logger)->run($output);
	}//end testAFailedImportIsAWarningNotAnAbortedUpgrade()
}//end class
