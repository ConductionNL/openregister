<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\UiController;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class UiControllerTest extends TestCase {
	/**
	 * The controller under test.
	 *
	 * @var UiController
	 */
	private UiController $controller;

	/**
	 * The mocked HTTP request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);

		$this->controller = new UiController(
			'openregister',
			$this->request
		);
	}

	/**
	 * Broad sweep over every SPA-mount route name.
	 *
	 * @param string $method The controller action to invoke.
	 *
	 * @return void
	 */
	#[DataProvider('spaRouteProvider')]
	public function testSpaRoutesReturnTemplateResponse(string $method): void {
		$result = $this->controller->$method();

		$this->assertInstanceOf(TemplateResponse::class, $result);
		$this->assertEquals('index', $result->getTemplateName());
	}

	/**
	 * Contract assertion shared by every explicit SPA-mount test below.
	 *
	 * Every deep-link route must answer with the SAME shell: the `index`
	 * template of the `openregister` app, HTTP 200, and a CSP whose
	 * connect-src is the instance's own origin only. A route that
	 * 500s or renders `error` would still be a TemplateResponse, which is why
	 * the status and template name are both asserted.
	 *
	 * @param TemplateResponse $response The response returned by an SPA route.
	 *
	 * @return void
	 */
	public static function connectSources(string $policy): string {
		preg_match('/(?:^|;)connect-src ([^;]*)/', $policy, $match);

		return trim($match[1] ?? '');
	}

		private function assertSpaShell(TemplateResponse $response): void {
		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame('openregister', $response->getApp());
		$this->assertSame(200, $response->getStatus());
		$this->assertSame([], $response->getParams());
		$this->assertSame(
			"'self'",
			self::connectSources(policy: $response->getContentSecurityPolicy()->buildPolicy()),
			'SPA shell may connect to its own origin only'
		);
	}

	/**
	 * The explicit per-endpoint tests below deliberately do NOT go through
	 * spaRouteProvider(): a data-provider drives the call through a variable
	 * method name (`$this->controller->$method()`), which is invisible to any
	 * static reader of this file — including gate-25's contract-coverage
	 * matcher, which looks for a literal `->endpoint(` call. Each registered
	 * public SPA route therefore gets its own named, literal call site.
	 *
	 * @return void
	 */
	public function testRegistersDetailsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->registersDetails());
	}

	public function testSchemasDetailsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->schemasDetails());
	}

	public function testIntegrationsViewServesSpaShell(): void {
		$this->assertSpaShell($this->controller->integrationsView());
	}

	public function testTablesServesSpaShell(): void {
		$this->assertSpaShell($this->controller->tables());
	}

	public function testConfigurationsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->configurations());
	}

	public function testSearchTrailServesSpaShell(): void {
		$this->assertSpaShell($this->controller->searchTrail());
	}

	public function testWebhooksServesSpaShell(): void {
		$this->assertSpaShell($this->controller->webhooks());
	}

	public function testWebhooksLogsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->webhooksLogs());
	}

	public function testEntitiesServesSpaShell(): void {
		$this->assertSpaShell($this->controller->entities());
	}

	public function testEntitiesDetailsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->entitiesDetails());
	}

	public function testAvgServesSpaShell(): void {
		$this->assertSpaShell($this->controller->avg());
	}

	public function testReportsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->reports());
	}

	public function testReportViewServesSpaShell(): void {
		$this->assertSpaShell($this->controller->reportView());
	}

	public function testEndpointsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->endpoints());
	}

	public function testEndpointLogsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->endpointLogs());
	}

	public function testTemplatesServesSpaShell(): void {
		$this->assertSpaShell($this->controller->templates());
	}

	public function testFeaturesRoadmapServesSpaShell(): void {
		$this->assertSpaShell($this->controller->featuresRoadmap());
	}

	/**
	 * The old account page sends the reader to the user settings dialog.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/declarative-pages/specs/openregister-app-manifest/spec.md#requirement-pages-the-shared-page-types-express-are-declared-not-custom
	 */
	public function testMyAccountRedirectsToTheUserSettingsDialog(): void {
		$response = $this->controller->myAccount();

		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertSame('./#user-settings', $response->getRedirectURL());
		$this->assertSame(303, $response->getStatus());
	}

	public function testApplicationDetailsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->applicationDetails());
	}

	public function testApplicationsServesSpaShell(): void {
		$this->assertSpaShell($this->controller->applications());
	}

	public function testFilesServesSpaShell(): void {
		$this->assertSpaShell($this->controller->files());
	}

	/**
	 * `objectDetail` is a SEPARATE action from `objects` on purpose — OC's
	 * router drops a duplicate route name, so `/objects/{register}/{schema}/{id}`
	 * needs its own action. Both must mount the same shell.
	 *
	 * @return void
	 */
	public function testObjectDetailServesSameShellAsObjects(): void {
		$detail = $this->controller->objectDetail();
		$list = $this->controller->objects();

		$this->assertSpaShell($detail);
		$this->assertSame($list->getTemplateName(), $detail->getTemplateName());
		$this->assertSame($list->getStatus(), $detail->getStatus());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function spaRouteProvider(): array {
		return [
			'registers' => ['registers'],
			'registersDetails' => ['registersDetails'],
			'schemas' => ['schemas'],
			'schemasDetails' => ['schemasDetails'],
			'sources' => ['sources'],
			'organisation' => ['organisation'],
			'objects' => ['objects'],
			'tables' => ['tables'],
			// NOTE: 'chat' removed — UiController never had a chat() SPA
			// route; `chat#*` in appinfo/routes.php are API-only endpoints
			// (ChatController), not a TemplateResponse page.
			'configurations' => ['configurations'],
			'deleted' => ['deleted'],
			'auditTrail' => ['auditTrail'],
			'searchTrail' => ['searchTrail'],
			'webhooks' => ['webhooks'],
			'webhooksLogs' => ['webhooksLogs'],
			'entities' => ['entities'],
			'entitiesDetails' => ['entitiesDetails'],
			'endpoints' => ['endpoints'],
			'endpointLogs' => ['endpointLogs'],
		];
	}

	/**
	 * A boot read that fails serves the error page with status 500 and the reason.
	 *
	 * @return void
	 */
	public function testAFailingBootReadServesTheErrorPage(): void {
		$reads = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ShellBootReadsInterface::class);
		$reads->expects($this->once())->method('provide')->willThrowException(new \Exception('initial state unavailable'));

		$response = (new UiController('openregister', $this->request, $reads))->registers();

		$this->assertSame('error', $response->getTemplateName());
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'initial state unavailable'], $response->getParams());
	}//end testAFailingBootReadServesTheErrorPage()
}//end class
