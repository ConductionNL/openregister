<?php

declare(strict_types=1);

/**
 * The hardening-report template gives the same figures as the route's answer before it read the template.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Service\Rbac\AdminGateInterface;
use OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadCeilingInterface;
use OCA\OpenRegister\Service\Hardening\HardeningReportAnswer;
use OCA\OpenRegister\Service\Hardening\ReportHardeningControls;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\Hardening\HardeningPosture;
use OCA\OpenRegister\Service\Hardening\HardeningReportService;
use OCA\OpenRegister\Service\Hardening\HardeningSettingsStore;
use OCA\OpenRegister\Service\Hardening\PlatformSecurityReader;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(ReportHardeningControls::class)]
#[CoversClass(HardeningReportAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\AddressAllowlist::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\FloorRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControl::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControlCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControlLabel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningPosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningReportService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningSettingsStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\ThrottledSurfaces::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ReportHardeningParityTest extends TestCase {

	/**
	 * An instance with controls below their floor and the password policy app not running.
	 *
	 * @return HardeningReportService
	 */
	private function service(): HardeningReportService {
		$stored = [
			'hardening_allowed_origins' => "https://a.example\nhttps://b.example",
			'hardening_floors' => '{"password.minimumLength":10,"upload.ceilingBytes":5,"origins.allowlistEntries":1}',
		];
		$ints = ['hardening_auth_attempts_per_identity' => 3, 'hardening_auth_lockout_seconds' => 60];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);
		$appConfig->method('getValueInt')->willReturnCallback(
			static fn (string $app, string $key, int $default = 0): int => ($ints[$key] ?? $default)
		);

		$platform = $this->createMock(PlatformSecurityReader::class);
		$platform->method('passwordPolicy')->willReturn(['minimumLength' => 4, 'blocksCommonPasswords' => 0, 'checksBreachDatabase' => null]);
		$platform->method('sessionPolicy')->willReturn(['lifetimeSeconds' => 999999, 'rememberLoginSeconds' => 1, 'secondFactorEnforced' => 1]);
		$platform->method('bruteForceState')->willReturn(['throttlerEnabled' => 0, 'delayMilliseconds' => 0, 'attempts' => 0, 'bypassListed' => false]);
		$platform->method('passwordPolicyRuns')->willReturn(false);
		$capabilities = $this->createMock(UploadCeilingInterface::class);
		$capabilities->method('uploadCeilingBytes')->willReturn(10);

		return new HardeningReportService(
			new HardeningPosture(
				new HardeningPolicy($appConfig),
				new HardeningSettingsStore($appConfig, new AuditTrailRecorder($this->createMock(AuditTrailMapperInterface::class)), $this->createMock(LoggerInterface::class)),
				$this->createMock(HardeningAuditWriter::class),
				$platform
			),
			$capabilities
		);
	}

	/**
	 * The seeded hardening-report template.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($register['x-openregister']['seedData']['objects']['report-templates'], null, 'slug');

		return $templates['hardening-report'];
	}

	/**
	 * Each section of the template, rendered by the engine's data source over this service, by key.
	 *
	 * @param HardeningReportService $service The controls.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rendered(HardeningReportService $service): array {
		$gate = $this->createMock(AdminGateInterface::class);
		$gate->method('isAdmin')->willReturn(true);
		$source = new ReportHardeningControls(hardening: $service, admin: $gate);

		$template = $this->template();
		$data = [];
		foreach ($template['sections'] as $section) {
			$run = new ReportSectionRun(
				source: new ReportSectionSource(template: $template, section: $section),
				section: $section,
				period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'),
			);
			$data[$section['key']] = $source->data(run: $run);
		}

		return $data;
	}

	public function testTheTemplateGivesTheSameFiguresAsTheOldReport(): void {
		$service = $this->service();
		$old = json_decode((string)json_encode($this->oldReport(service: $service)), true);
		$new = $this->rendered(service: $service);

		$this->assertNotSame([], $old['failing'], 'the fixture has controls below their floor');
		$oldRows = array_map(
			static fn (array $row): array => array_map(static fn (string $field): mixed => (array_key_exists($field, $row) === true ? $row[$field] : ''), ReportHardeningControls::ROW_FIELDS),
			$old['controls']
		);
		$this->assertSame($oldRows, json_decode((string)json_encode($new['controls']['table']['rows']), true));
		$this->assertSame($old['failing'], array_column($new['failing']['table']['rows'], 0));
		$this->assertSame(count($old['failing']), $new['failingCount']['groups'][0]['value']);
	}

	public function testTheObservationsTheRouteKeepsAreTheReportsOwn(): void {
		$service = $this->service();
		$observed = $service->observed();

		$this->assertSame($this->oldReport(service: $service)['observed'], $observed);
		$this->assertSame(false, $observed['passwordPolicyRuns']);
		$this->assertArrayHasKey('addressAllowlists', $observed);
	}

	public function testTheRouteAnswerFromTheEngineEqualsTheOldReport(): void {
		$service = $this->service();
		$gate = $this->createMock(AdminGateInterface::class);
		$gate->method('isAdmin')->willReturn(true);
		$answer = new HardeningReportAnswer(controls: new ReportHardeningControls(hardening: $service, admin: $gate), hardening: $service);

		$old = json_decode((string)json_encode($this->oldReport(service: $service)), true);
		$new = json_decode((string)json_encode($answer->answer(template: $this->template())), true);
		unset($old['generated'], $new['generated']);

		$this->assertSame($old, $new);
		$this->assertFalse($new['meetsAllFloors']);
	}

	/**
	 * The shape the route answered before it read the template, rebuilt from the
	 * service's controls and observations: the reference the engine is held to.
	 *
	 * @param HardeningReportService $service The service.
	 *
	 * @return array<string, mixed>
	 */
	private function oldReport(HardeningReportService $service): array {
		$controls = $service->controls();
		$failing  = [];
		foreach ($controls as $control) {
			if ($control->meetsFloor() === false) {
				$failing[] = $control->label->id;
			}
		}

		return [
			'meetsAllFloors' => ($failing === []),
			'failing' => $failing,
			'controls' => array_map(static fn ($control): array => $control->jsonSerialize(), $controls),
			'observed' => $service->observed(),
		];
	}
}
