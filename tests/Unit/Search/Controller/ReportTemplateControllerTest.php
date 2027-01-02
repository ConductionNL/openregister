<?php

/**
 * Tests for ReportTemplateController: POST /api/reports/generate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Controller\ReportTemplateController;
use OCA\OpenRegister\Search\Controller\Support\ReportGenerationFailures;
use OCA\OpenRegister\Search\Controller\Support\ReportsControllerServices;
use OCA\OpenRegister\Search\Service\Reporting\ReportJsonCache;
use OCA\OpenRegister\Search\Service\Reporting\ReportJsonSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(ReportTemplateController::class)]
#[CoversClass(ReportPeriod::class)]
#[CoversClass(ReportGenerationFailures::class)]
#[CoversClass(ReportJsonCache::class)]
#[CoversClass(ReportJsonSection::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\ReportsControllerServices::class)]
#[UsesClass(NotAuthorizedException::class)]
class ReportTemplateControllerTest extends TestCase {

	/**
	 * The report cache's backing store, shared by the controllers of one test.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * The json report the generator answers.
	 *
	 * @var array<string, mixed>
	 */
	private const JSON_REPORT = [
		'version'  => 1,
		'sections' => [
			['key' => 'total', 'title' => 'Total', 'period' => '2026', 'type' => 'total', 'groups' => [['key' => 'Total', 'value' => 5]]],
			['key' => 'cases', 'title' => 'Cases', 'period' => '2026', 'type' => 'grouped', 'groups' => [['key' => 'open', 'value' => 3]]],
			[
				'key' => 'cases', 'title' => 'Cases', 'period' => '2025', 'type' => 'grouped',
				'groups' => [['key' => 'open', 'value' => 2]], 'comparison' => 'previous-year',
			],
		],
	];

	/**
	 * How often the generator rendered, across the controllers of one test.
	 *
	 * @var int
	 */
	private int $renders = 0;

	private function cache(string $reader = 'alice'): ReportJsonCache {
		$backend = $this->createMock(ICache::class);
		$backend->method('get')->willReturnCallback(fn (string $key): mixed => ($this->store[$key] ?? null));
		$backend->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($backend);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($reader);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ReportJsonCache($factory, $session, $this->createMock(LoggerInterface::class));
	}//end cache()

	private function controller(
		array $params,
		?\Throwable $generatorError = null,
		?\Throwable $findError = null,
		?array &$seen = null,
		string $reader = 'alice',
	): ReportTemplateController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		if ($findError !== null) {
			$finder->method('find')->willThrowException($findError);
		} else {
			$entity = new ObjectEntity();
			$entity->setObject(['name' => 'Jaarcijfers', 'fiscalYearStart' => 7, 'sections' => [['key' => 't', 'type' => 'total']]]);
			$finder->method('find')->willReturn($entity);
		}

		$generator = $this->createMock(ReportTemplateGenerator::class);
		if ($generatorError !== null) {
			$generator->method('generate')->willThrowException($generatorError);
		} else {
			$generator->method('generate')->willReturnCallback(
				function (array $template, ReportPeriod $period, string $format) use (&$seen): array {
					$this->renders++;
					$seen = ['template' => $template, 'from' => $period->from, 'to' => $period->to, 'format' => $format];
					if ($format === 'json') {
						return ['mime' => 'application/json', 'filename' => 'jaarcijfers.json', 'bytes' => json_encode(self::JSON_REPORT)];
					}

					return ['mime' => 'application/pdf', 'filename' => 'jaarcijfers.pdf', 'bytes' => '%PDF'];
				}
			);
		}

		return new ReportTemplateController($request, $generator, new ReportsControllerServices(
			$this->createMock(ReportRenderService::class),
			$finder,
			$this->createMock(LoggerInterface::class)
		), $this->cache($reader));
	}//end controller()

	public function testAYearRendersTheTemplateOverThatCalendarYear(): void {
		$seen = null;
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026', 'format' => 'PDF'], null, null, $seen)->generate();

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame(['2026-01-01', '2026-12-31', 'pdf'], [$seen['from'], $seen['to'], $seen['format']]);
		$this->assertSame('Jaarcijfers', $seen['template']['name']);
	}//end testAYearRendersTheTemplateOverThatCalendarYear()

	public function testJsonIsAnsweredAsTheResponseBodyForAScreenOrWidgetToRead(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026', 'format' => 'json'])->generate();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(self::JSON_REPORT, $response->getData());
		$this->assertSame('miss', $response->getHeaders()['X-OR-Cache']);
	}//end testJsonIsAnsweredAsTheResponseBodyForAScreenOrWidgetToRead()

	public function testAWidgetReadsOneSectionByItsKey(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026', 'format' => 'json', 'section' => 'cases'])->generate();

		$this->assertSame(self::JSON_REPORT['sections'][1], $response->getData());
	}//end testAWidgetReadsOneSectionByItsKey()

	public function testAWidgetReadsOneSectionByItsPosition(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026', 'format' => 'json', 'section' => '0'])->generate();

		$this->assertSame(self::JSON_REPORT['sections'][0], $response->getData());
	}//end testAWidgetReadsOneSectionByItsPosition()

	public function testASectionTheReportDoesNotHaveIsNotFound(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026', 'format' => 'json', 'section' => 'nope'])->generate();

		$this->assertSame(404, $response->getStatus());
	}//end testASectionTheReportDoesNotHaveIsNotFound()

	public function testAWidgetReadsTheComparisonBlockThePeriodNames(): void {
		$params   = ['templateId' => 'abc', 'year' => '2026', 'format' => 'json', 'section' => 'cases', 'period' => 'previous-year'];
		$response = $this->controller($params)->generate();

		$this->assertSame(self::JSON_REPORT['sections'][2], $response->getData());
	}//end testAWidgetReadsTheComparisonBlockThePeriodNames()

	public function testAPeriodTheSectionDoesNotHaveIsNotFoundAndNamed(): void {
		$params   = ['templateId' => 'abc', 'year' => '2026', 'format' => 'json', 'section' => 'total', 'period' => 'previous-year'];
		$response = $this->controller($params)->generate();

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'The report has no section total for the period previous-year'], $response->getData());
	}//end testAPeriodTheSectionDoesNotHaveIsNotFoundAndNamed()

	public function testASecondReadWithinTheCacheLifetimeIsServedFromTheReportCache(): void {
		$params = ['templateId' => 'abc', 'year' => '2026', 'format' => 'json', 'section' => 'cases'];
		$this->controller($params)->generate();
		$second = $this->controller($params)->generate();

		$this->assertSame(1, $this->renders);
		$this->assertSame('hit', $second->getHeaders()['X-OR-Cache']);
		$this->assertSame(self::JSON_REPORT['sections'][1], $second->getData());
	}//end testASecondReadWithinTheCacheLifetimeIsServedFromTheReportCache()

	public function testAFreshReadRendersAgainAndRefreshesTheKeptRender(): void {
		$params = ['templateId' => 'abc', 'year' => '2026', 'format' => 'json'];
		$this->controller($params)->generate();
		$fresh = $this->controller($params + ['fresh' => 'true'])->generate();
		$after = $this->controller($params)->generate();

		$this->assertSame(2, $this->renders);
		$this->assertSame('fresh', $fresh->getHeaders()['X-OR-Cache']);
		$this->assertSame('hit', $after->getHeaders()['X-OR-Cache']);
	}//end testAFreshReadRendersAgainAndRefreshesTheKeptRender()

	public function testAnotherReaderIsNeverServedTheFirstReadersRender(): void {
		$params = ['templateId' => 'abc', 'year' => '2026', 'format' => 'json'];
		$this->controller($params, null, null, $seen, 'alice')->generate();
		$this->controller($params, null, null, $seen, 'bob')->generate();
		$this->controller(['templateId' => 'abc', 'year' => '2025', 'format' => 'json'], null, null, $seen, 'alice')->generate();

		$this->assertSame(3, $this->renders);
	}//end testAnotherReaderIsNeverServedTheFirstReadersRender()

	public function testFlatFromAndToSetThePeriodForAWidgetsParams(): void {
		$seen = null;
		$this->controller(['templateId' => 'abc', 'from' => '2026-04-01', 'to' => '2026-06-30', 'format' => 'json'], null, null, $seen)->generate();

		$this->assertSame(['2026-04-01', '2026-06-30'], [$seen['from'], $seen['to']]);
	}//end testFlatFromAndToSetThePeriodForAWidgetsParams()

	public function testADateRangeIsTakenAsGiven(): void {
		$seen = null;
		$this->controller(['templateId' => '12', 'dateRange' => ['from' => '2026-03-01', 'to' => '2026-03-07']], null, null, $seen)->generate();

		$this->assertSame(['2026-03-01', '2026-03-07', 'pdf'], [$seen['from'], $seen['to'], $seen['format']]);
	}//end testADateRangeIsTakenAsGiven()

	/**
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function testAFiscalYearRunsFromTheTemplatesStartMonthToTheDayBeforeItAYearLater(): void {
		$seen = null;
		$this->controller(['templateId' => 'abc', 'fiscalYear' => '2026'], null, null, $seen)->generate();

		$this->assertSame(['2025-07-01', '2026-06-30'], [$seen['from'], $seen['to']]);
	}//end testAFiscalYearRunsFromTheTemplatesStartMonthToTheDayBeforeItAYearLater()

	public function testWithoutATemplateIdTheRequestIsRefused(): void {
		$response = $this->controller(['year' => '2026'])->generate();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
	}//end testWithoutATemplateIdTheRequestIsRefused()

	public function testWithoutAPeriodTheRequestIsRefused(): void {
		$this->assertSame(400, $this->controller(['templateId' => 'abc'])->generate()->getStatus());
	}//end testWithoutAPeriodTheRequestIsRefused()

	public function testATemplateTheCallerCannotSeeIsNotFound(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026'], null, new DoesNotExistException('gone'))->generate();

		$this->assertSame(404, $response->getStatus());
	}//end testATemplateTheCallerCannotSeeIsNotFound()

	public function testASectionTheCallerMayNotReadIsForbidden(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026'], new NotAuthorizedException('no read'))->generate();

		$this->assertSame(403, $response->getStatus());
	}//end testASectionTheCallerMayNotReadIsForbidden()

	public function testAMalformedTemplateIsABadRequest(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026'], new InvalidArgumentException('no sections'))->generate();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'no sections'], $response->getData());
	}//end testAMalformedTemplateIsABadRequest()

	public function testAnUnexpectedFailureSaysNothingInternal(): void {
		$response = $this->controller(['templateId' => 'abc', 'year' => '2026'], new \LogicException('secret path'))->generate();

		$this->assertSame(500, $response->getStatus());
		$this->assertStringNotContainsString('secret', json_encode($response->getData()));
	}//end testAnUnexpectedFailureSaysNothingInternal()
}//end class
