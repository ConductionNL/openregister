<?php

/**
 * OpenRegister Scheduled Report Service
 *
 * Validation, ownership-scoped CRUD, due-computation, and execution for
 * ScheduledReport rows — composes ExportService, FileService-equivalent
 * Files delivery, and Nextcloud notifications into recurring report
 * delivery (ADR-Leaf-First).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCP\AppFramework\Db\Entity;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Db\ScheduledReportMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthOptions;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ReportCaller;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportsInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportUpdate;
use OCA\OpenRegister\Service\Connection\ConnectionReportForbiddenException;
use OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface;
use OCA\OpenRegister\Service\Export\ExportProfileService;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\Mail\IMailer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;

/**
 * Service for managing and executing scheduled report exports.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.TooManyMethods)           The email-delivery leg
 *     (scheduled-report-email-delivery) added recipient resolution,
 *     attachment/oversize-fallback, and row-count helpers alongside the
 *     original Files-delivery/CRUD/due-check methods; each is a small,
 *     single-purpose private helper — splitting them into a second class
 *     would just relocate the method count behind an extra collaborator,
 *     same reasoning as ExcessiveClassComplexity below.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Owns validation, CRUD,
 *     due-computation, and single-report execution (export/deliver/notify)
 *     in one cohesive unit per design.md; splitting execution into its own
 *     class would just relocate the complexity behind an extra collaborator.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
class ScheduledReportService implements ScheduledReportsInterface {

	/**
	 * Export formats a scheduled report may use — a deliberate subset of
	 * `ExportService`'s supported set (excludes `json`; see design.md).
	 *
	 * @var string[]
	 */
	public const ALLOWED_FORMATS = ['csv', 'excel', 'pdf'];

	/**
	 * Supported schedule cadences (no cron expressions — see design.md).
	 *
	 * @var string[]
	 */
	public const ALLOWED_SCHEDULE_TYPES = ['daily', 'weekly', 'monthly'];

	/**
	 * Supported delivery modes. `files` is the original, pre-email-delivery
	 * behaviour and remains the default so existing reports are unaffected.
	 *
	 * @var string[]
	 */
	public const ALLOWED_DELIVERY_MODES = ['files', 'email', 'both'];

	/**
	 * The body line of an export too large to attach (a backend catalogue key: keep it in l10n/*.json).
	 *
	 * @var string
	 */
	private const OVERSIZE_NOTICE = 'The export (%1$s) exceeds the %2$sMB email attachment limit and was not attached. '
		. 'It has been saved to your Nextcloud Files at %3$s%4$s instead.';

	/**
	 * Maximum number of recipient email addresses a report may configure.
	 *
	 * @var int
	 */
	public const MAX_RECIPIENTS = 20;

	/**
	 * Maximum export size, in bytes, that is attached directly to the
	 * delivery email. Larger exports fall back to Files delivery plus a
	 * link in the email body — SMTP servers/relays commonly cap message
	 * size well under typical export sizes for large registers.
	 *
	 * @var int
	 */
	public const MAX_EMAIL_ATTACHMENT_BYTES = 10485760;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var ScheduledReportMapperInterface
	 */
	private readonly ScheduledReportMapperInterface $mapper;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var ExportService
	 */
	private readonly ExportService $exportService;

	/**
	 * The owner's user manager, session, Files root and notifications.
	 *
	 * @var ScheduledReportOwnerServices
	 */
	private readonly ScheduledReportOwnerServices $ownerServices;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var IMailer
	 */
	private readonly IMailer $mailer;

	/**
	 * Renders the delivery mail in the owner's language; null leaves it in English.
	 *
	 * @var IFactory|null
	 */
	private readonly ?IFactory $l10nFactory;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var ExportProfileService|null
	 */
	private readonly ?ExportProfileService $profileService;

	/**
	 * Collaborator, assigned from its bundle in the constructor.
	 *
	 * @var ExportRunRecorder|null
	 */
	private readonly ?ExportRunRecorder $exportRuns;

	/**
	 * Runs the connection-health kind; null when it was not wired in.
	 *
	 * @var ConnectionHealthReportInterface|null
	 */
	private readonly ?ConnectionHealthReportInterface $connectionReports;

	/**
	 * Runs the report-template kind; null when it was not wired in.
	 *
	 * @var ScheduledTemplateReportInterface|null
	 */
	private readonly ?ScheduledTemplateReportInterface $templateReports;

	/**
	 * Expands the `@admins` recipient token; null when it was not wired in.
	 *
	 * @var AdminRecipientExpander|null
	 */
	private readonly ?AdminRecipientExpander $adminRecipients;

	/**
	 * Constructor.
	 *
	 * @param ScheduledReportStores    $stores    Report, register and schema stores.
	 * @param ScheduledReportExporters $exporters Export engine, profile runner and run recorder.
	 * @param ScheduledReportDelivery  $delivery  Owner-facing services and the mail transport.
	 * @param LoggerInterface          $logger    Logger.
	 */
	public function __construct(
		ScheduledReportStores $stores,
		ScheduledReportExporters $exporters,
		ScheduledReportDelivery $delivery,
		LoggerInterface $logger,
	) {
		$this->mapper = $stores->mapper;
		$this->registerMapper = $stores->registerMapper;
		$this->schemaMapper = $stores->schemaMapper;
		$this->exportService = $exporters->exportService;
		$this->ownerServices = $delivery->owner;
		$this->logger = $logger;
		$this->mailer = $delivery->mailer;
		$this->l10nFactory = $delivery->l10nFactory;
		$this->config = $delivery->config;
		$this->profileService = $exporters->profileService;
		$this->exportRuns = $exporters->exportRuns;
		$this->connectionReports = $exporters->connectionReports;
		$this->templateReports = $exporters->templateReports;
		$this->adminRecipients = $delivery->adminRecipients;
	}//end __construct()

	/**
	 * Find a scheduled report by id.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return ScheduledReportInterface&Entity
	 *
	 * @throws DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function find(int $id): ScheduledReportInterface&Entity {
		return $this->mapper->find(id: $id);
	}//end find()

	/**
	 * List the reports owned by a user.
	 *
	 * @param string $ownerUid The owning uid.
	 *
	 * @return ScheduledReportInterface[]
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function findForOwner(string $ownerUid): array {
		return $this->mapper->findByOwner(owner: $ownerUid);
	}//end findForOwner()

	/**
	 * List every scheduled report (admin listing).
	 *
	 * @return ScheduledReportInterface[]
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function findAllForAdmin(): array {
		return $this->mapper->findAll();
	}//end findAllForAdmin()

	/**
	 * Create a scheduled report owned by the given user.
	 *
	 * @param array<string,mixed> $data Request payload.
	 * @param string $ownerUid The owning uid (always the caller — self-service creation).
	 *
	 * @return ScheduledReportInterface&Entity
	 *
	 * @throws InvalidArgumentException When validation fails.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function create(array $data, string $ownerUid): ScheduledReportInterface&Entity {
		$this->validate(data: $data);

		$report = $this->mapper->newReport();
		$report->setOwner($ownerUid);
		$this->setSource(report: $report, values: $data);
		$report->setProfileId($this->coerceNullableInt(value: ($data['profileId'] ?? null)));
		$this->applyKind(report: $report, data: $data);
		$this->setSchedule(report: $report, values: $this->withScheduleDefaults(data: $data));
		self::markNew(report: $report);

		return $this->mapper->insert(entity: $report);
	}//end create()

	/**
	 * Set what a report exports: name, register, schema, filters and format.
	 *
	 * @param ScheduledReportInterface&Entity     $report The report.
	 * @param array<string,mixed> $values The validated payload.
	 *
	 * @return void
	 */
	private function setSource(ScheduledReportInterface&Entity $report, array $values): void {
		$report->setName((string)$values['name']);
		$report->setRegisterId((int)($values['registerId'] ?? 0));
		$report->setSchemaId($this->coerceNullableInt(value: ($values['schemaId'] ?? null)));
		$report->setFilters(json_encode(($values['filters'] ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		$report->setFormat((string)($values['format'] ?? ''));
	}//end setSource()

	/**
	 * Set when and where a report is delivered: schedule, folder, mode and recipients.
	 *
	 * @param ScheduledReportInterface&Entity     $report The report.
	 * @param array<string,mixed> $values The validated payload, every schedule and delivery key present.
	 *
	 * @return void
	 */
	private function setSchedule(ScheduledReportInterface&Entity $report, array $values): void {
		$report->setScheduleType((string)$values['scheduleType']);
		$report->setScheduleHour((int)$values['scheduleHour']);
		$report->setScheduleDayOfWeek($this->coerceNullableInt(value: $values['scheduleDayOfWeek']));
		$report->setScheduleDayOfMonth($this->coerceNullableInt(value: $values['scheduleDayOfMonth']));
		$report->setDeliveryFolder((string)$values['deliveryFolder']);
		$report->setDeliveryMode((string)$values['deliveryMode']);
		$report->setRecipients(
			json_encode($this->normalizeRecipients(recipients: $values['recipients']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);
	}//end setSchedule()

	/**
	 * The schedule and delivery keys of a new report, with the defaults of a key it does not send.
	 *
	 * @param array<string,mixed> $data The create payload.
	 *
	 * @return array<string,mixed> The schedule and delivery values.
	 */
	private function withScheduleDefaults(array $data): array {
		return [
			'scheduleType' => $data['scheduleType'],
			'scheduleHour' => ($data['scheduleHour'] ?? 0),
			'scheduleDayOfWeek' => ($data['scheduleDayOfWeek'] ?? null),
			'scheduleDayOfMonth' => ($data['scheduleDayOfMonth'] ?? null),
			'deliveryFolder' => ($data['deliveryFolder'] ?? 'Reports/'),
			'deliveryMode' => ($data['deliveryMode'] ?? $this->defaultDeliveryMode(data: $data)),
			'recipients' => ($data['recipients'] ?? []),
		];
	}//end withScheduleDefaults()

	/**
	 * Stamp a new report: enabled, never run, created and updated now.
	 *
	 * @param ScheduledReportInterface&Entity $report The new report.
	 *
	 * @return void
	 */
	private static function markNew(ScheduledReportInterface&Entity $report): void {
		$now = new DateTime();
		$report->setEnabled(true);
		$report->setLastRunAt(null);
		$report->setLastStatus(null);
		$report->setLastError(null);
		$report->setCreatedAt($now);
		$report->setUpdatedAt($now);
	}//end markNew()

	/**
	 * Update an existing scheduled report. Only the owner or an admin may update.
	 *
	 * @param ScheduledReportUpdate $update The report id, the fields to update and who asks.
	 *
	 * @return ScheduledReportInterface&Entity
	 *
	 * @throws DoesNotExistException When no row matches.
	 * @throws RuntimeException When the caller does not own the row and is not an admin.
	 * @throws InvalidArgumentException When validation fails.
	 * @throws ConnectionReportForbiddenException When a non-administrator touches a connection report.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function applyUpdate(ScheduledReportUpdate $update): ScheduledReportInterface&Entity {
		$report = $this->mapper->find(id: $update->id);
		$this->assertMayAccess(report: $report, caller: $update->caller);
		$this->assertMayChangeKind(report: $report, update: $update);

		$this->applyFields(report: $report, data: $update->data);
		$report->setUpdatedAt(new DateTime());

		return $this->mapper->update(entity: $report);
	}//end applyUpdate()

	/**
	 * Refuse a non-administrator a connection report, existing or asked for.
	 *
	 * @param ScheduledReportInterface&Entity       $report The stored report.
	 * @param ScheduledReportUpdate $update The fields to update and who asks.
	 *
	 * @return void
	 *
	 * @throws ConnectionReportForbiddenException When the caller is not an administrator.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 */
	private function assertMayChangeKind(ScheduledReportInterface&Entity $report, ScheduledReportUpdate $update): void {
		if ($update->caller->isAdmin === true) {
			return;
		}

		$asked = ($update->data['kind'] ?? null);
		$health = ScheduledReportInterface::KIND_CONNECTION_HEALTH;
		if ($report->getKindOrDefault() === $health || $asked === $health) {
			throw new ConnectionReportForbiddenException();
		}
	}//end assertMayChangeKind()

	/**
	 * Merge the update payload over the stored report, validate it and set the fields.
	 *
	 * @param ScheduledReportInterface&Entity     $report The stored report.
	 * @param array<string,mixed> $data   The update payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When validation fails.
	 */
	private function applyFields(ScheduledReportInterface&Entity $report, array $data): void {
		// Merge with existing values so a partial update doesn't blow away
		// fields the caller didn't send.
		$merged = $this->mergedPayload(report: $report, data: $data);
		$this->validate(data: $merged);

		$this->setSource(report: $report, values: $merged);
		if (array_key_exists('profileId', $data) === true) {
			$report->setProfileId($this->coerceNullableInt(value: $data['profileId']));
		}

		$this->applyKind(report: $report, data: $merged);
		$this->setSchedule(report: $report, values: $merged);
		if (array_key_exists('enabled', $data) === true) {
			$report->setEnabled((bool)$data['enabled']);
		}
	}//end applyFields()

	/**
	 * The stored report's fields overlaid with the ones the update sends.
	 *
	 * The schema and the two schedule days take an explicit null from the update;
	 * every other field keeps its stored value when the update sends null or nothing.
	 *
	 * @param ScheduledReportInterface&Entity     $report The stored report.
	 * @param array<string,mixed> $data   The update payload.
	 *
	 * @return array<string,mixed> The merged payload, in the shape create() validates.
	 */
	private function mergedPayload(ScheduledReportInterface&Entity $report, array $data): array {
		$merged = array_merge(
			self::storedSource(report: $report),
			self::storedSchedule(report: $report),
			['kind' => $report->getKindOrDefault(), 'options' => $report->getOptionsArray()]
		);
		foreach (array_keys($merged) as $key) {
			$sent = array_key_exists($key, $data);
			if ($sent === true && ($data[$key] !== null || in_array($key, self::tables()['nullableUpdateFields'], true) === true)) {
				$merged[$key] = $data[$key];
			}
		}

		return $merged;
	}//end mergedPayload()

	/**
	 * The stored report's source fields, in the shape create() validates.
	 *
	 * @param ScheduledReportInterface&Entity $report The stored report.
	 *
	 * @return array<string,mixed>
	 */
	private static function storedSource(ScheduledReportInterface&Entity $report): array {
		return [
			'name' => $report->getName(),
			'registerId' => $report->getRegisterId(),
			'schemaId' => $report->getSchemaId(),
			'filters' => $report->getFiltersArray(),
			'format' => $report->getFormat(),
		];
	}//end storedSource()

	/**
	 * The stored report's schedule and delivery fields, in the shape create() validates.
	 *
	 * @param ScheduledReportInterface&Entity $report The stored report.
	 *
	 * @return array<string,mixed>
	 */
	private static function storedSchedule(ScheduledReportInterface&Entity $report): array {
		return [
			'scheduleType' => $report->getScheduleType(),
			'scheduleHour' => $report->getScheduleHour(),
			'scheduleDayOfWeek' => $report->getScheduleDayOfWeek(),
			'scheduleDayOfMonth' => $report->getScheduleDayOfMonth(),
			'deliveryFolder' => $report->getDeliveryFolder(),
			'deliveryMode' => ($report->getDeliveryMode() ?? 'files'),
			'recipients' => $report->getRecipientsArray(),
		];
	}//end storedSchedule()

	/**
	 * Delete a scheduled report. Only the owner or an admin may delete.
	 *
	 * @param int          $id     The scheduled report id.
	 * @param ReportCaller $caller Who asks.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When no row matches.
	 * @throws RuntimeException When the caller does not own the row and is not an admin.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function deleteAs(int $id, ReportCaller $caller): void {
		$report = $this->mapper->find(id: $id);
		$this->assertMayAccess(report: $report, caller: $caller);
		$this->mapper->delete(entity: $report);
	}//end deleteAs()

	/**
	 * Assert the caller owns the report or is an admin.
	 *
	 * @param ScheduledReportInterface $report The report.
	 * @param ReportCaller             $caller Who asks.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the assertion fails.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function assertMayAccess(ScheduledReportInterface $report, ReportCaller $caller): void {
		if ($caller->isAdmin === true) {
			return;
		}

		if ($report->getOwner() === $caller->uid) {
			return;
		}

		throw new RuntimeException('You do not have permission to access this scheduled report.');
	}//end assertMayAccess()

	/**
	 * Validate a create/update payload. Register/schema existence is checked
	 * via the caller's own request-scoped RBAC/multi-tenancy session (not an
	 * explicit owner parameter) — configuration-time validation intentionally
	 * uses the same access lens as every other read the caller performs.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When any field is invalid.
	 */
	private function validate(array $data): void {
		$kind = ($data['kind'] ?? ScheduledReportInterface::KIND_EXPORT);
		if (in_array($kind, ConnectionHealthOptions::KINDS, true) === false) {
			throw new InvalidArgumentException(sprintf('kind must be one of: %s', implode(', ', ConnectionHealthOptions::KINDS)));
		}

		if ($kind === ScheduledReportInterface::KIND_CONNECTION_HEALTH) {
			$this->validateConnectionHealth(data: $data);
			return;
		}

		if ($kind === ScheduledReportInterface::KIND_REPORT_TEMPLATE) {
			$this->validateTemplateReport(data: $data);
			return;
		}

		$this->validateExport(data: $data);
	}//end validate()

	/**
	 * Validate an export report: source, format, schedule, delivery mode and recipients.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a field is invalid.
	 */
	private function validateExport(array $data): void {
		$this->assertRequiredFields(data: $data);
		$this->assertRegisterAccessible(registerId: $data['registerId']);
		$schemaId = $this->accessibleSchemaId(data: $data);
		$this->assertFormat(format: ($data['format'] ?? null), schemaId: $schemaId);

		$scheduleType = ($data['scheduleType'] ?? null);
		$this->assertScheduleType(scheduleType: $scheduleType);
		$this->assertScheduleHour(data: $data);
		$this->assertWeeklyDay(scheduleType: $scheduleType, data: $data);
		$this->assertMonthlyDay(scheduleType: $scheduleType, data: $data);

		$this->assertDeliveryMode(deliveryMode: ($data['deliveryMode'] ?? 'files'));
		$this->validateRecipients(recipients: ($data['recipients'] ?? []));
	}//end validateExport()

	/**
	 * Validate a connection-health report: a name, a schedule, e-mail delivery,
	 * recipients and options. It needs no register or schema.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not valid.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectionHealthOptions::normalise() is a stateless validator
	 *     (no static property), and validation must work when the kind itself is not wired in.
	 */
	private function validateConnectionHealth(array $data): void {
		if (empty($data['name']) === true) {
			throw new InvalidArgumentException('A name is required.');
		}

		$scheduleType = ($data['scheduleType'] ?? null);
		$this->assertScheduleType(scheduleType: $scheduleType);
		$this->assertScheduleHour(data: $data);
		$this->assertWeeklyDay(scheduleType: $scheduleType, data: $data);
		$this->assertMonthlyDay(scheduleType: $scheduleType, data: $data);

		if (($data['deliveryMode'] ?? 'email') !== 'email') {
			throw new InvalidArgumentException('A connection-health report is delivered by e-mail.');
		}

		$this->validateRecipients(recipients: ($data['recipients'] ?? []));
		ConnectionHealthOptions::normalise(options: ($data['options'] ?? []));
	}//end validateConnectionHealth()

	/**
	 * Validate a report-template report: a name, a schedule, a delivery mode,
	 * recipients and options naming the template. It needs no register or schema:
	 * the template names its own data source.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not valid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectionHealthOptions::normalise() is that kind's pure option validator.
	 */
	private function validateTemplateReport(array $data): void {
		if (empty($data['name']) === true) {
			throw new InvalidArgumentException('A name is required.');
		}

		$scheduleType = ($data['scheduleType'] ?? null);
		$this->assertScheduleType(scheduleType: $scheduleType);
		$this->assertScheduleHour(data: $data);
		$this->assertWeeklyDay(scheduleType: $scheduleType, data: $data);
		$this->assertMonthlyDay(scheduleType: $scheduleType, data: $data);
		$this->assertDeliveryMode(deliveryMode: ($data['deliveryMode'] ?? 'files'));
		$this->validateRecipients(recipients: ($data['recipients'] ?? []));
		$this->templateOptions(options: ($data['options'] ?? null));
	}//end validateTemplateReport()

	/**
	 * The validated options of a report-template report; refused when this instance cannot run one.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{templateId: string, period: string, format: string} The options.
	 *
	 * @throws InvalidArgumentException When the options are not valid or report templates are not available.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	private function templateOptions(mixed $options): array {
		if ($this->templateReports === null) {
			throw new InvalidArgumentException('Report templates are not available on this instance.');
		}

		return $this->templateReports->validOptions(options: $options);
	}//end templateOptions()

	/**
	 * Set the kind and its options; a connection-health report has no register,
	 * schema or profile, is a CSV and goes by e-mail.
	 *
	 * @param ScheduledReportInterface&Entity     $report The report.
	 * @param array<string,mixed> $data   The validated payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectionHealthOptions::normalise() is that kind's pure option validator.
	 */
	private function applyKind(ScheduledReportInterface&Entity $report, array $data): void {
		$kind = (string)($data['kind'] ?? ScheduledReportInterface::KIND_EXPORT);
		$report->setKind($kind);
		if ($kind === ScheduledReportInterface::KIND_REPORT_TEMPLATE) {
			$this->applyTemplateKind(report: $report, data: $data);
			return;
		}

		if ($kind === ScheduledReportInterface::KIND_CONNECTION_HEALTH) {
			self::applyConnectionHealthKind(report: $report, data: $data);
		}
	}//end applyKind()

	/**
	 * A report-template report: validated template options, no export source.
	 *
	 * @param ScheduledReportInterface&Entity     $report The report.
	 * @param array<string,mixed> $data   The validated payload.
	 *
	 * @return void
	 */
	private function applyTemplateKind(ScheduledReportInterface&Entity $report, array $data): void {
		$options = $this->templateOptions(options: ($data['options'] ?? null));
		self::clearSource(report: $report, format: $options['format']);
		$report->setOptions(json_encode($options, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}//end applyTemplateKind()

	/**
	 * A connection-health report: a CSV with that kind's options, no export source.
	 *
	 * @param ScheduledReportInterface&Entity     $report The report.
	 * @param array<string,mixed> $data   The validated payload.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectionHealthOptions::normalise() is that kind's pure option validator.
	 */
	private static function applyConnectionHealthKind(ScheduledReportInterface&Entity $report, array $data): void {
		self::clearSource(report: $report, format: 'csv');
		$report->setOptions(
			json_encode(ConnectionHealthOptions::normalise(options: ($data['options'] ?? [])), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);
	}//end applyConnectionHealthKind()

	/**
	 * Clear the register, schema and profile of a report that exports no objects, and set its format.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param string          $format The format of what it produces instead.
	 *
	 * @return void
	 */
	private static function clearSource(ScheduledReportInterface&Entity $report, string $format): void {
		$report->setRegisterId(null);
		$report->setSchemaId(null);
		$report->setProfileId(null);
		$report->setFormat($format);
	}//end clearSource()

	/**
	 * The delivery mode when none was sent: e-mail for a connection-health report, Files otherwise.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return string The delivery mode.
	 */
	private function defaultDeliveryMode(array $data): string {
		if (($data['kind'] ?? ScheduledReportInterface::KIND_EXPORT) === ScheduledReportInterface::KIND_CONNECTION_HEALTH) {
			return 'email';
		}

		return 'files';
	}//end defaultDeliveryMode()

	/**
	 * Refuse a payload without a name or a register.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When either is empty.
	 */
	private function assertRequiredFields(array $data): void {
		if (empty($data['name']) === true) {
			throw new InvalidArgumentException('A name is required.');
		}

		if (empty($data['registerId']) === true) {
			throw new InvalidArgumentException('A registerId is required.');
		}
	}//end assertRequiredFields()

	/**
	 * Refuse a register the caller cannot read.
	 *
	 * @param mixed $registerId The register id.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the register cannot be found with multi-tenancy on.
	 */
	private function assertRegisterAccessible(mixed $registerId): void {
		try {
			$this->registerMapper->find($registerId, _multitenancy: true);
		} catch (\Throwable $e) {
			throw new InvalidArgumentException('Register not found or not accessible.');
		}
	}//end assertRegisterAccessible()

	/**
	 * The payload's schema id, refused when given and the caller cannot read it.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return int|null The schema id, or null when none is given.
	 *
	 * @throws InvalidArgumentException When the schema cannot be found with multi-tenancy on.
	 */
	private function accessibleSchemaId(array $data): ?int {
		$schemaId = $this->coerceNullableInt(value: ($data['schemaId'] ?? null));
		if ($schemaId !== null) {
			try {
				$this->schemaMapper->find($schemaId, _multitenancy: true);
			} catch (\Throwable $e) {
				throw new InvalidArgumentException('Schema not found or not accessible.');
			}
		}

		return $schemaId;
	}//end accessibleSchemaId()

	/**
	 * Refuse an unknown format, and CSV without a schema.
	 *
	 * @param mixed    $format   The format.
	 * @param int|null $schemaId The schema id.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the format is not allowed here.
	 */
	private function assertFormat(mixed $format, ?int $schemaId): void {
		if (in_array($format, self::ALLOWED_FORMATS, true) === false) {
			throw new InvalidArgumentException(
				sprintf('format must be one of: %s', implode(', ', self::ALLOWED_FORMATS))
			);
		}

		if ($format === 'csv' && $schemaId === null) {
			throw new InvalidArgumentException('CSV export requires a specific schemaId.');
		}
	}//end assertFormat()

	/**
	 * Refuse an unknown schedule type.
	 *
	 * @param mixed $scheduleType The schedule type.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not allowed.
	 */
	private function assertScheduleType(mixed $scheduleType): void {
		if (in_array($scheduleType, self::ALLOWED_SCHEDULE_TYPES, true) === false) {
			throw new InvalidArgumentException(
				sprintf('scheduleType must be one of: %s', implode(', ', self::ALLOWED_SCHEDULE_TYPES))
			);
		}
	}//end assertScheduleType()

	/**
	 * Refuse an hour outside 0-23.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the hour is out of range.
	 */
	private function assertScheduleHour(array $data): void {
		$scheduleHour = (int)($data['scheduleHour'] ?? 0);
		if ($scheduleHour < 0 || $scheduleHour > 23) {
			throw new InvalidArgumentException('scheduleHour must be between 0 and 23.');
		}
	}//end assertScheduleHour()

	/**
	 * Refuse a weekly schedule without a day of the week in 0-6.
	 *
	 * @param mixed               $scheduleType The schedule type.
	 * @param array<string,mixed> $data         The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the day is missing or out of range.
	 */
	private function assertWeeklyDay(mixed $scheduleType, array $data): void {
		if ($scheduleType !== 'weekly') {
			return;
		}

		$dayOfWeek = $this->coerceNullableInt(value: ($data['scheduleDayOfWeek'] ?? null));
		if ($dayOfWeek === null || $dayOfWeek < 0 || $dayOfWeek > 6) {
			throw new InvalidArgumentException('scheduleDayOfWeek (0-6) is required when scheduleType is weekly.');
		}
	}//end assertWeeklyDay()

	/**
	 * Refuse a monthly schedule without a day of the month in 1-28.
	 *
	 * @param mixed               $scheduleType The schedule type.
	 * @param array<string,mixed> $data         The payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the day is missing or out of range.
	 */
	private function assertMonthlyDay(mixed $scheduleType, array $data): void {
		if ($scheduleType !== 'monthly') {
			return;
		}

		$dayOfMonth = $this->coerceNullableInt(value: ($data['scheduleDayOfMonth'] ?? null));
		if ($dayOfMonth === null || $dayOfMonth < 1 || $dayOfMonth > 28) {
			throw new InvalidArgumentException('scheduleDayOfMonth (1-28) is required when scheduleType is monthly.');
		}
	}//end assertMonthlyDay()

	/**
	 * Refuse an unknown delivery mode.
	 *
	 * @param mixed $deliveryMode The delivery mode.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not allowed.
	 */
	private function assertDeliveryMode(mixed $deliveryMode): void {
		if (in_array($deliveryMode, self::ALLOWED_DELIVERY_MODES, true) === false) {
			throw new InvalidArgumentException(
				sprintf('deliveryMode must be one of: %s', implode(', ', self::ALLOWED_DELIVERY_MODES))
			);
		}
	}//end assertDeliveryMode()

	/**
	 * Validate a recipients payload: must be an array of strings, each a
	 * syntactically valid email address, capped at {@see self::MAX_RECIPIENTS}.
	 * An empty/absent array is always valid — it means "default to the
	 * owner's own email at run time" (see `resolveRecipients()`).
	 *
	 * @param mixed $recipients The raw payload value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the payload isn't a valid recipient list.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	private function validateRecipients(mixed $recipients): void {
		if (is_array($recipients) === false) {
			throw new InvalidArgumentException('recipients must be an array of email addresses.');
		}

		if (count($recipients) > self::MAX_RECIPIENTS) {
			throw new InvalidArgumentException(sprintf('recipients cannot exceed %d addresses.', self::MAX_RECIPIENTS));
		}

		foreach ($recipients as $email) {
			if ($email === AdminRecipientExpander::TOKEN) {
				continue;
			}

			$this->assertRecipientAddress(email: $email);
		}
	}//end validateRecipients()

	/**
	 * Refuse a recipient that is not a string holding a valid email address.
	 *
	 * @param mixed $email One recipient.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not a valid email address.
	 */
	private function assertRecipientAddress(mixed $email): void {
		if (is_string($email) === false) {
			throw new InvalidArgumentException(sprintf('"%s" is not a valid email address.', gettype($email)));
		}

		// Trimmed the same way normalizeRecipients() will store it —
		// incidental whitespace shouldn't fail validation only to have
		// the trimmed form pass moments later.
		if (filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
			throw new InvalidArgumentException(sprintf('"%s" is not a valid email address.', $email));
		}
	}//end assertRecipientAddress()

	/**
	 * Normalize an already-validated recipients payload to a de-duplicated
	 * list of trimmed email strings ready for JSON storage.
	 *
	 * @param mixed $recipients The raw payload value (already passed {@see validateRecipients()}).
	 *
	 * @return string[]
	 */
	private function normalizeRecipients(mixed $recipients): array {
		if (is_array($recipients) === false) {
			return [];
		}

		return $this->uniqueTrimmedStrings(values: $recipients);
	}//end normalizeRecipients()

	/**
	 * The string values, trimmed, without empties and duplicates, in order.
	 *
	 * @param array $values The values.
	 *
	 * @return string[]
	 */
	private function uniqueTrimmedStrings(array $values): array {
		$normalized = [];
		foreach ($values as $email) {
			if (is_string($email) === false) {
				continue;
			}

			$trimmed = trim($email);
			if ($trimmed !== '' && in_array($trimmed, $normalized, true) === false) {
				$normalized[] = $trimmed;
			}
		}

		return $normalized;
	}//end uniqueTrimmedStrings()

	/**
	 * Coerce a value to a nullable int. Empty string and null both become null.
	 *
	 * @param mixed $value Input.
	 *
	 * @return ?int
	 */
	private function coerceNullableInt(mixed $value): ?int {
		if ($value === null || $value === '') {
			return null;
		}

		if (is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end coerceNullableInt()

	/**
	 * Whether a report is due to run now.
	 *
	 * Catch-up-safe elapsed-period check per design.md: due when never run,
	 * or when at least a full schedule period has elapsed since the last run.
	 * Disabled reports are never due.
	 *
	 * @param ScheduledReportInterface $report The report to check.
	 * @param DateTimeInterface $now The reference time.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function isDue(ScheduledReportInterface $report, DateTimeInterface $now): bool {
		if ($report->getEnabled() !== true) {
			return false;
		}

		$lastRunAt = $report->getLastRunAt();
		if ($lastRunAt === null) {
			return true;
		}

		$periods       = self::tables()['periodSeconds'];
		$periodSeconds = ($periods[$report->getScheduleType()] ?? $periods['daily']);
		$elapsed = ($now->getTimestamp() - $lastRunAt->getTimestamp());

		return $elapsed >= $periodSeconds;
	}//end isDue()

	/**
	 * Execute a single scheduled report: export as the owner, deliver per
	 * `deliveryMode` (Files, email, or both), notify the owner, and persist
	 * the outcome. Never throws — all failures (including
	 * `ExportTooLargeException`) are caught, recorded on the report, and
	 * notified, so a caller (job or run-now) can iterate a batch without
	 * per-report try/catch of its own (though callers SHOULD still wrap
	 * this call for defence in depth — see ScheduledReportJob).
	 *
	 * The email leg is isolated from the Files leg: when `deliveryMode` is
	 * `both` and Files delivery succeeds but email fails, the run is marked
	 * `email_failed` (not `failed`) — the export WAS delivered, just not by
	 * every requested channel. When `deliveryMode` is `email` only and the
	 * email leg fails outright, the run is marked `failed` since nothing was
	 * delivered.
	 *
	 * @param ScheduledReportInterface $report The report to run.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the report is not a stored ScheduledReport row.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[\Override]
	public function runOne(ScheduledReportInterface $report): void {
		if (($report instanceof Entity) === false) {
			throw new InvalidArgumentException('Only a stored ScheduledReport row can run.');
		}

		$owner = $this->ownerOrFail(report: $report);
		if ($owner === null) {
			return;
		}

		$this->runAsOwner(run: new ScheduledReportRun(report: $report, owner: $owner));
	}//end runOne()

	/**
	 * Produce and deliver a run in its owner's session; a failure marks the report failed.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return void
	 */
	private function runAsOwner(ScheduledReportRun $run): void {
		$previousUser = $this->ownerServices->userSession->getUser();
		$this->ownerServices->userSession->setUser($run->owner);

		try {
			$this->produceAndDeliver(run: $run);
		} catch (\Throwable $e) {
			$this->failRun(report: $run->report, error: $e);
		} finally {
			$this->ownerServices->userSession->setUser($previousUser);
		}
	}//end runAsOwner()

	/**
	 * The report owner's account, or null when it no longer exists: the run is then
	 * logged and marked failed.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return IUser|null The owner, or null.
	 */
	private function ownerOrFail(ScheduledReportInterface&Entity $report): ?IUser {
		$ownerUid = $report->getOwner();
		$owner = null;
		if ($ownerUid !== null) {
			$owner = $this->ownerServices->userManager->get($ownerUid);
		}

		if ($owner === null) {
			$this->logger->warning(
				message: '[ScheduledReportService] Owner account not found — skipping run',
				context: ['file' => __FILE__, 'line' => __LINE__, 'reportId' => $report->getId(), 'owner' => $ownerUid]
			);
			$this->markFailed(report: $report, error: 'Owner account no longer exists.');
		}

		return $owner;
	}//end ownerOrFail()

	/**
	 * Produce the export and deliver it to Files and/or e-mail, as the owner.
	 *
	 * @param ScheduledReportRun $run The run of the report for its owner.
	 *
	 * @return void
	 */
	private function produceAndDeliver(ScheduledReportRun $run): void {
		$report = $run->report;
		$run->export = $this->runExport(report: $report, owner: $run->owner);
		if (($run->export['quiet'] ?? false) === true) {
			// A quiet day under onlyWhenAttention: a success with no mail.
			$this->markSucceeded(report: $report, note: ConnectionHealthOptions::QUIET_DAY);
			return;
		}

		$this->deliverLegs(run: $run);
		$this->finalizeOutcome(run: $run);
	}//end produceAndDeliver()

	/**
	 * Deliver the produced export: the Files leg, the run's record, then the e-mail leg.
	 *
	 * @param ScheduledReportRun $run The run, with its export.
	 *
	 * @return void
	 */
	private function deliverLegs(ScheduledReportRun $run): void {
		$report = $run->report;
		$run->filename = $this->buildFilename(report: $report);
		$mode = ($report->getDeliveryMode() ?? 'files');
		$this->deliverFilesLeg(run: $run, mode: $mode);

		// Record the run. Until this existed, a scheduled report wrote a
		// copy of the register into somebody's Files and this platform
		// then knew nothing about it: not who held it, not how many rows
		// it carried, and not when it should stop existing. The file is
		// what the sweep deletes; the row is what an administrator is
		// asked about, and it outlives the file.
		$this->recordRun(run: $run);

		if (in_array($mode, ['email', 'both'], true) === true) {
			$run->emailFailureReason = $this->deliverToEmail(run: $run);
		}
	}//end deliverLegs()

	/**
	 * Save the export into the owner's Files when the delivery mode asks for it.
	 *
	 * @param ScheduledReportRun $run  The run.
	 * @param string             $mode The delivery mode: files, email or both.
	 *
	 * @return void
	 */
	private function deliverFilesLeg(ScheduledReportRun $run, string $mode): void {
		if (in_array($mode, ['files', 'both'], true) === false) {
			return;
		}

		$run->file = $this->deliverToFiles(run: $run);
		$run->delivered = true;
	}//end deliverFilesLeg()

	/**
	 * Log a failed run, mark the report failed and tell its owner.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param \Throwable      $error  Why it failed; a too-large export is a warning, anything else an error.
	 *
	 * @return void
	 */
	private function failRun(ScheduledReportInterface&Entity $report, \Throwable $error): void {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'reportId' => $report->getId(), 'error' => $error->getMessage()];
		$tooLarge = ($error instanceof ExportTooLargeException);
		if ($tooLarge === true) {
			$this->logger->warning(message: '[ScheduledReportService] Export too large', context: $context);
		}

		if ($tooLarge === false) {
			$this->logger->error(message: '[ScheduledReportService] Scheduled report run failed', context: $context);
		}

		$this->markFailed(report: $report, error: $error->getMessage());
		$this->notifyFailed(report: $report, reason: $error->getMessage());
	}//end failRun()

	/**
	 * Determine and persist a run's final outcome from its two independent
	 * delivery legs, then notify the owner. Extracted out of `runOne()` as
	 * three mutually-exclusive early-return cases (rather than an
	 * if/elseif/else chain inline) so each outcome reads as a single,
	 * self-contained rule:
	 *  - no email failure                       → `success`.
	 *  - email failed, but Files already delivered → `email_failed` (isolated).
	 *  - email failed and nothing else delivered    → `failed`.
	 *
	 * @param ScheduledReportRun $run The run, after both legs.
	 *
	 * @return void
	 */
	private function finalizeOutcome(ScheduledReportRun $run): void {
		$report = $run->report;
		$emailFailureReason = $run->emailFailureReason;
		if ($emailFailureReason === null) {
			$this->markSucceeded(report: $report, note: self::recipientNote(run: $run));
			$this->notifyDelivered(run: $run);
			return;
		}

		$this->finalizeEmailFailure(run: $run, reason: $emailFailureReason);
	}//end finalizeOutcome()

	/**
	 * The outcome of a run whose email leg failed.
	 *
	 * @param ScheduledReportRun $run    The run, after both legs.
	 * @param string             $reason Why the email leg failed.
	 *
	 * @return void
	 */
	private function finalizeEmailFailure(ScheduledReportRun $run, string $reason): void {
		$report = $run->report;
		if ($run->delivered === true) {
			// Files delivery (the requested Files/both leg) succeeded —
			// don't report a hard failure, but do surface the distinct
			// email problem.
			$this->markEmailFailed(report: $report, error: $reason);
			$this->notifyDelivered(run: $run);
			return;
		}

		// Email-only mode and the email leg failed — nothing was delivered.
		$this->markFailed(report: $report, error: $reason);
		$this->notifyFailed(report: $report, reason: $reason);
	}//end finalizeEmailFailure()

	/**
	 * The notes on skipped recipients, as one line; null when there are none.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return string|null
	 */
	private static function recipientNote(ScheduledReportRun $run): ?string {
		if ($run->recipientNotes === []) {
			return null;
		}

		return implode(' ', $run->recipientNotes);
	}//end recipientNote()

	/**
	 * Resolve register/schema and run the format-appropriate ExportService
	 * method (unchanged from the original `exportBytes()` call surface —
	 * still exactly one `ExportService` call per format, preserving prior
	 * behaviour/tests), also deriving a best-effort object row count for the
	 * email body. Row counting never risks turning an otherwise-successful
	 * export into a failure: `csv`'s count is parsed from the bytes already
	 * produced (no extra fetch), `excel`'s count comes from the `Spreadsheet`
	 * object already returned by `exportToExcel()`, and `pdf`'s count is a
	 * best-effort secondary call swallowed on any error (see
	 * `bestEffortRowCount()`).
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param \OCP\IUser $owner The impersonated owner (drives RBAC-aware admin-metadata column visibility).
	 *
	 * @return array{bytes: string, rowCount: int}
	 *
	 * @throws ExportTooLargeException When the pdf row cap is exceeded.
	 */
	private function runExport(ScheduledReportInterface&Entity $report, \OCP\IUser $owner): array {
		if ($report->getKindOrDefault() === ScheduledReportInterface::KIND_CONNECTION_HEALTH) {
			return $this->runConnectionReport(report: $report);
		}

		if ($report->getKindOrDefault() === ScheduledReportInterface::KIND_REPORT_TEMPLATE) {
			if ($this->templateReports === null) {
				throw new RuntimeException('Report templates are not available on this instance.');
			}

			return $this->templateReports->run(options: $report->getOptionsArray(), now: new DateTimeImmutable());
		}

		if ($report->getProfileId() !== null) {
			return $this->runProfileExport(report: $report, owner: $owner);
		}

		return $this->runRegisterExport(report: $report, owner: $owner);
	}//end runExport()

	/**
	 * Export the report's register (and schema) with its filters, in its format.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param \OCP\IUser      $owner  The owner the export runs as.
	 *
	 * @return array{bytes: string, rowCount: int} The exported bytes and their row count.
	 */
	private function runRegisterExport(ScheduledReportInterface&Entity $report, \OCP\IUser $owner): array {
		$query = $this->exportQuery(report: $report, owner: $owner);
		switch ($report->getFormat()) {
			case 'csv':
				$bytes = $this->exportService->exportToCsv(request: $this->exportRequest(query: $query));
				return ['bytes' => $bytes, 'rowCount' => $this->countCsvRows(csv: $bytes)];
			case 'pdf':
				return $this->exportPdf(query: $query);
			default:
				return $this->exportXlsx(query: $query);
		}//end switch
	}//end runRegisterExport()

	/**
	 * Export the query as an XLSX workbook.
	 *
	 * @param ScheduledReportExportQuery $query The export query.
	 *
	 * @return array{bytes: string, rowCount: int} The workbook bytes and their row count.
	 */
	private function exportXlsx(ScheduledReportExportQuery $query): array {
		$spreadsheet = $this->exportService->exportToExcel(request: $this->exportRequest(query: $query));
		return [
			'bytes' => $this->spreadsheetToXlsxBytes(spreadsheet: $spreadsheet),
			'rowCount' => $this->countSpreadsheetRows(spreadsheet: $spreadsheet),
		];
	}//end exportXlsx()

	/**
	 * The export query of a report: its register, its schema (null for all) and its filters, as its owner.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param \OCP\IUser     $owner  The owner the export runs as.
	 *
	 * @return ScheduledReportExportQuery
	 */
	private function exportQuery(ScheduledReportInterface&Entity $report, \OCP\IUser $owner): ScheduledReportExportQuery {
		$register = $this->registerMapper->find($report->getRegisterId(), _rbac: false, _multitenancy: false);
		$schema = null;
		if ($report->getSchemaId() !== null) {
			$schema = $this->schemaMapper->find($report->getSchemaId(), _rbac: false, _multitenancy: false);
		}

		return new ScheduledReportExportQuery(register: $register, schema: $schema, filters: $report->getFiltersArray(), owner: $owner);
	}//end exportQuery()

	/**
	 * Build the connection report, as the owner already in the session.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return array<string, mixed> The CSV, its row count, and what the mail says.
	 *
	 * @throws RuntimeException When the kind is not wired in, or integriq is not installed.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 */
	private function runConnectionReport(ScheduledReportInterface&Entity $report): array {
		if ($this->connectionReports === null) {
			throw new RuntimeException('The connection report is not available on this instance.');
		}

		return $this->connectionReports->run(options: $report->getOptionsArray(), now: new DateTimeImmutable());
	}//end runConnectionReport()

	/**
	 * Run the export profile this schedule names, as its owner.
	 *
	 * The owner's access is what the file holds, because `runOne()` has already
	 * put the owner in the session and the profile service resolves the export
	 * verb against the uid it is handed. A schedule owned by somebody who may
	 * read half the register produces that half.
	 *
	 * REFUSES LOUDLY WHEN THE PROFILE SERVICE IS ABSENT. The dependency is
	 * optional only so that callers built before this change still construct,
	 * and a schedule that names a profile it cannot run must fail rather than
	 * quietly export something else.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param \OCP\IUser $owner The impersonated owner.
	 *
	 * @return array{bytes: string, rowCount: int} The file and its row count.
	 *
	 * @throws RuntimeException When the profile cannot be run.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function runProfileExport(ScheduledReportInterface&Entity $report, \OCP\IUser $owner): array {
		if ($this->profileService === null) {
			throw new RuntimeException(
				'This scheduled report names export profile ' . (string)$report->getProfileId()
				. ', and the export profile service is not available to run it.'
			);
		}

		$profile = $this->profileService->find(id: (int)$report->getProfileId());
		$written = $this->profileService->run(profile: $profile, actorUid: $owner->getUID());

		return ['bytes' => $written['bytes'], 'rowCount' => $written['rowCount']];
	}//end runProfileExport()

	/**
	 * Count data rows in CSV bytes (total non-empty lines minus the header row).
	 *
	 * @param string $csv The CSV content.
	 *
	 * @return int
	 */
	private function countCsvRows(string $csv): int {
		$lines = array_filter(explode("\n", $csv), static fn ($line) => trim($line) !== '');

		return max(0, (count($lines) - 1));
	}//end countCsvRows()

	/**
	 * Sum data-row counts (excluding each sheet's header row) across every
	 * sheet in a spreadsheet.
	 *
	 * @param Spreadsheet $spreadsheet The spreadsheet.
	 *
	 * @return int
	 */
	private function countSpreadsheetRows(Spreadsheet $spreadsheet): int {
		$rows = 0;
		foreach ($spreadsheet->getAllSheets() as $sheet) {
			$rows += max(0, ($sheet->getHighestRow() - 1));
		}

		return $rows;
	}//end countSpreadsheetRows()

	/**
	 * The export-service request for a scheduled report's export.
	 *
	 * @param ScheduledReportExportQuery $query What to export, and as whom.
	 *
	 * @return ObjectExportRequest
	 */
	private function exportRequest(ScheduledReportExportQuery $query): ObjectExportRequest {
		return new ObjectExportRequest(
			register: $query->register,
			schema: $query->schema,
			filters: $query->filters,
			currentUser: $query->owner,
		);
	}//end exportRequest()

	/**
	 * Render a pdf export, with a best-effort row count for the email body.
	 *
	 * @param ScheduledReportExportQuery $query What to export, and as whom.
	 *
	 * @return array{bytes: string, rowCount: int}
	 *
	 * @throws ExportTooLargeException When the pdf row cap is exceeded.
	 */
	private function exportPdf(ScheduledReportExportQuery $query): array {
		$bytes = $this->exportService->exportToPdf(request: $this->exportRequest(query: $query));

		return ['bytes' => $bytes, 'rowCount' => $this->bestEffortRowCount(query: $query)];
	}//end exportPdf()

	/**
	 * Best-effort row count for a pdf export, used only for the delivery
	 * email body — never allowed to turn an otherwise-successful pdf export
	 * into a failure.
	 *
	 * @param ScheduledReportExportQuery $query What was exported, and as whom.
	 *
	 * @return int
	 */
	private function bestEffortRowCount(ScheduledReportExportQuery $query): int {
		try {
			$spreadsheet = $this->exportService->exportToExcel(request: $this->exportRequest(query: $query));
			return $this->countSpreadsheetRows(spreadsheet: $spreadsheet);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[ScheduledReportService] Could not derive pdf export row count for email body',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return 0;
		}
	}//end bestEffortRowCount()

	/**
	 * Write a PhpSpreadsheet Spreadsheet to raw XLSX bytes.
	 *
	 * @param Spreadsheet $spreadsheet The spreadsheet.
	 *
	 * @return string Raw XLSX bytes.
	 */
	private function spreadsheetToXlsxBytes(Spreadsheet $spreadsheet): string {
		$writer = new Xlsx($spreadsheet);
		ob_start();
		$writer->save('php://output');
		return (string) ob_get_clean();
	}//end spreadsheetToXlsxBytes()

	/**
	 * Build the dated delivery filename for a report.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return string
	 * @SuppressWarnings(PHPMD.StaticAccess) ConnectionHealthOptions::normalise() is that kind's pure option validator.
	 */
	private function buildFilename(ScheduledReportInterface&Entity $report): string {
		if ($report->getKindOrDefault() === ScheduledReportInterface::KIND_CONNECTION_HEALTH) {
			return 'connection-report-' . (new DateTime())->format('Y-m-d') . '.csv';
		}

		$slug = $this->slugify(value: (string)$report->getName());
		$date = (new DateTime())->format('Y-m-d');

		return sprintf('%s_%s.%s', $slug, $date, $this->fileExtension(report: $report));
	}//end buildFilename()

	/**
	 * The extension of a report's delivered file: the profile's format when it
	 * runs one, else the template's format, else the report's own format.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return string
	 */
	private function fileExtension(ScheduledReportInterface&Entity $report): string {
		$extension = match ($report->getFormat()) {
			'csv' => 'csv',
			'pdf' => 'pdf',
			default => 'xlsx',
		};

		// A template report writes the format its options name (ods and html included).
		if ($report->getKindOrDefault() === ScheduledReportInterface::KIND_REPORT_TEMPLATE && $this->templateReports !== null) {
			$extension = $this->templateReports->validOptions(options: $report->getOptionsArray())['format'];
		}

		return $this->profileExtension(report: $report) ?? $extension;
	}//end fileExtension()

	/**
	 * The format of the profile a report runs, or null when it runs none or the
	 * profile cannot be read.
	 *
	 * A profile writes its own format, and the name has to say so: a file
	 * called .xlsx holding csv bytes is the kind of thing a receiving system
	 * opens once and never trusts again.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return string|null
	 */
	private function profileExtension(ScheduledReportInterface&Entity $report): ?string {
		if ($report->getProfileId() === null || $this->profileService === null) {
			return null;
		}

		try {
			return ($this->profileService->find(id: (int)$report->getProfileId())->getFormat() ?? 'csv');
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[ScheduledReportService] Could not read the profile format for the filename',
				context: ['file' => __FILE__, 'line' => __LINE__, 'reportId' => $report->getId(), 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end profileExtension()

	/**
	 * Slugify a value for use in a filename.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function slugify(string $value): string {
		$slug = strtolower(trim($value));
		$slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $slug;
		$slug = trim($slug, '-');
		if ($slug === '') {
			return 'report';
		}

		return $slug;
	}//end slugify()

	/**
	 * Deliver rendered bytes into the owner's Files, under the configured
	 * (sanitized) delivery folder. Mirrors `ReportRenderJob::writeToFiles()`'s
	 * ownership + path-traversal hardening.
	 *
	 * @param ScheduledReportRun $run The run, with its export and filename.
	 *
	 * @return File The file it wrote, so the export run can name it. Without a file id
	 *              the sweep has nothing to delete and the retention is a label on a row.
	 *
	 * @throws RuntimeException When the delivery folder is rejected or the user folder is unavailable.
	 */
	private function deliverToFiles(ScheduledReportRun $run): File {
		$filename = $run->filename;
		$folder = $this->deliveryFolder(run: $run);
		if ($folder->nodeExists(path: $filename) === true) {
			$existing = $folder->get(path: $filename);
			if ($existing instanceof File === false) {
				throw new RuntimeException('Report file ' . $filename . ' is a folder, not a file.');
			}

			$existing->putContent(data: $run->bytes());

			// The node is RETURNED rather than discarded so the run can name
			// the file it produced. Without a file id the sweep has nothing to
			// delete, and the retention would be a label on a row.
			return $existing;
		}

		return $folder->newFile(path: $filename, content: $run->bytes());
	}//end deliverToFiles()

	/**
	 * The owner's delivery folder (default `Reports`), created when missing.
	 *
	 * @param ScheduledReportRun $run The run, with its report and owner.
	 *
	 * @return Folder The folder the report file goes in.
	 *
	 * @throws RuntimeException When the owner has no Files folder, the path traverses, or it names a file.
	 */
	private function deliveryFolder(ScheduledReportRun $run): Folder {
		$userFolder = $this->ownerFolder(run: $run);
		$folderPath = self::deliveryFolderPath(report: $run->report);
		if ($userFolder->nodeExists(path: $folderPath) === false) {
			$userFolder->newFolder(path: $folderPath);
		}

		$folder = $userFolder->get(path: $folderPath);
		if ($folder instanceof Folder === false) {
			throw new RuntimeException('Delivery folder ' . $folderPath . ' is a file, not a folder.');
		}

		return $folder;
	}//end deliveryFolder()

	/**
	 * The owner's Nextcloud Files folder.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return Folder
	 *
	 * @throws RuntimeException When the owner has no Files folder.
	 */
	private function ownerFolder(ScheduledReportRun $run): Folder {
		try {
			return $this->ownerServices->rootFolder->getUserFolder(userId: $run->owner->getUID());
		} catch (NotFoundException $e) {
			throw new RuntimeException('Owner Nextcloud Files folder unavailable: ' . $e->getMessage());
		}
	}//end ownerFolder()

	/**
	 * The report's delivery folder path, trimmed of slashes; `Reports` when none is set.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the path traverses.
	 */
	private static function deliveryFolderPath(ScheduledReportInterface&Entity $report): string {
		$folderPath = trim((string)($report->getDeliveryFolder() ?? 'Reports/'), '/');
		if ($folderPath === '') {
			$folderPath = 'Reports';
		}

		if (str_contains($folderPath, '..') === true) {
			throw new RuntimeException('Delivery folder contains a path-traversal segment and was rejected.');
		}

		return $folderPath;
	}//end deliveryFolderPath()

	/**
	 * Record what this run produced.
	 *
	 * Never throws. A report that delivered its file and then failed to write
	 * its own record should not be reported as a failed report: the copy is
	 * out there either way, and a swallowed record is a gap in the area rather
	 * than a lost delivery. The gap is logged.
	 *
	 * @param ScheduledReportRun $run The run, with its export and the file it wrote, if any.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function recordRun(ScheduledReportRun $run): void {
		if ($this->exportRuns === null) {
			return;
		}

		try {
			$this->exportRuns->record(
				origin: self::exportRunOrigin(run: $run),
				content: $this->exportRunContent(run: $run),
				file: $this->exportRunFile(run: $run),
				retentionSeconds: $this->retentionFor(report: $run->report)
			);
		} catch (\Throwable $e) {
			$this->logUnrecordedRun(run: $run, error: $e);
		}
	}//end recordRun()

	/**
	 * Log that a delivered report's export run could not be recorded.
	 *
	 * @param ScheduledReportRun $run   The run.
	 * @param \Throwable         $error Why recording failed.
	 *
	 * @return void
	 */
	private function logUnrecordedRun(ScheduledReportRun $run, \Throwable $error): void {
		$this->logger->warning(
			message: '[ScheduledReportService] The report delivered but its export run was not recorded',
			context: ['file' => __FILE__, 'line' => __LINE__, 'reportId' => $run->report->getId(), 'error' => $error->getMessage()]
		);
	}//end logUnrecordedRun()

	/**
	 * Who and what produced a run's export: the scheduled report, its owner and its name.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return ExportRunOrigin
	 */
	private static function exportRunOrigin(ScheduledReportRun $run): ExportRunOrigin {
		$report = $run->report;
		return new ExportRunOrigin(
			source: 'scheduled-report',
			actor: $run->owner->getUID(),
			profile: (string)($report->getName() ?? ('report-' . (string)$report->getId()))
		);
	}//end exportRunOrigin()

	/**
	 * What a run's export holds: format, row count, register and schema.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return ExportRunContent
	 */
	private function exportRunContent(ScheduledReportRun $run): ExportRunContent {
		$report = $run->report;
		return new ExportRunContent(
			format: (string)($report->getFormat() ?? 'csv'),
			rowCount: (int)($run->export['rowCount'] ?? 0),
			registerName: $this->nullableString(value: $report->getRegisterId()),
			schemaName: $this->nullableString(value: $report->getSchemaId())
		);
	}//end exportRunContent()

	/**
	 * The file a run wrote, as the export run records it (no id or path when it wrote none).
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return ExportRunFile The recorded file.
	 */
	private function exportRunFile(ScheduledReportRun $run): ExportRunFile {
		return new ExportRunFile(
			filename: $run->filename,
			fileId: $run->file?->getId(),
			filePath: $run->file?->getPath()
		);
	}//end exportRunFile()

	/**
	 * The retention a run of this report is produced under.
	 *
	 * A report that runs a profile copies the profile's retention, null
	 * meaning the profile keeps its files. A report without a profile keeps
	 * the recorder's default. Read once, at production: the run stores it, so
	 * a later profile edit does not move this file's deadline.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return int|null Seconds, or null to keep the file.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-export-expires-and-the-row-outlives-the-file
	 */
	private function retentionFor(ScheduledReportInterface&Entity $report): ?int {
		if ($report->getProfileId() === null || $this->profileService === null) {
			return ExportRunRecorder::DEFAULT_RETENTION_SECONDS;
		}

		try {
			return $this->profileService->find(id: (int)$report->getProfileId())->getRetentionSeconds();
		} catch (\Throwable $e) {
			// The profile ran a moment ago; if it cannot be read now, the safe
			// direction is the default expiry, never keeping a copy forever.
			return ExportRunRecorder::DEFAULT_RETENTION_SECONDS;
		}
	}//end retentionFor()

	/**
	 * An identifier as a string, or null when it is absent.
	 *
	 * @param mixed $value The identifier.
	 *
	 * @return string|null The identifier.
	 */
	private function nullableString($value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end nullableString()

	/**
	 * Deliver the export by email (deliveryMode email|both). Attaches the
	 * export when it's under {@see self::MAX_EMAIL_ATTACHMENT_BYTES}; over
	 * that cap, the attachment is omitted and, if it wasn't already written
	 * by the Files leg, the export is written to Files as a fallback so the
	 * data is never silently lost — the email body then links to it instead.
	 *
	 * Never throws — every failure (no resolvable recipient, Files fallback
	 * failure, `IMailer::send()` failure) is caught and returned as a
	 * human-readable reason string so `runOne()` can decide, based on
	 * whether the Files leg already succeeded, whether this is a hard
	 * failure or an isolated `email_failed` detail.
	 *
	 * @param ScheduledReportRun $run The run; its Files leg already ran when `delivered` is set (mode `both`).
	 *
	 * @return string|null The failure reason, or null on success.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	private function deliverToEmail(ScheduledReportRun $run): ?string {
		$recipients = $this->resolveRecipients(run: $run);
		if (count($recipients) === 0) {
			return 'No valid recipient email address available (no recipients configured and the owner has no email on file).';
		}

		return $this->oversizeFallbackFailure(run: $run) ?? $this->sendEmail(run: $run, recipients: $recipients);
	}//end deliverToEmail()

	/**
	 * Write an export too large to attach to Files, when the Files leg has not
	 * already, so the data is never silently lost.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return string|null The failure reason, or null when nothing failed.
	 */
	private function oversizeFallbackFailure(ScheduledReportRun $run): ?string {
		if ($this->isOversize(run: $run) === false || $run->delivered === true) {
			return null;
		}

		try {
			$this->deliverToFiles(run: $run);
		} catch (\Throwable $e) {
			return 'Export exceeds the email attachment size limit and the Files fallback failed: ' . $e->getMessage();
		}

		return null;
	}//end oversizeFallbackFailure()

	/**
	 * Send the report email.
	 *
	 * @param ScheduledReportRun $run        The run.
	 * @param array<string,string> $recipients Email address => display name.
	 *
	 * @return string|null The failure reason, or null on success.
	 */
	private function sendEmail(ScheduledReportRun $run, array $recipients): ?string {
		try {
			// Nextcloud's mailer does not throw when the mail server refuses or
			// cannot be reached: it logs and returns the recipients it failed.
			$failed = $this->mailer->send($this->composeEmail(run: $run, recipients: $recipients));
		} catch (\Throwable $e) {
			return 'Email delivery failed: ' . $e->getMessage();
		}

		if ($failed !== []) {
			return 'Email delivery failed for ' . implode(', ', array_map('strval', $failed)) . '.';
		}

		return null;
	}//end sendEmail()

	/**
	 * Whether the export is too large to attach to an email.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return bool
	 */
	private function isOversize(ScheduledReportRun $run): bool {
		return (strlen($run->bytes()) > self::MAX_EMAIL_ATTACHMENT_BYTES);
	}//end isOversize()

	/**
	 * The delivery email for a run: subject, body and, when it fits, the export attached.
	 *
	 * @param ScheduledReportRun   $run        The run.
	 * @param array<string,string> $recipients Email address => display name.
	 *
	 * @return \OCP\Mail\IMessage The message, ready to send.
	 */
	private function composeEmail(ScheduledReportRun $run, array $recipients): \OCP\Mail\IMessage {
		$report = $run->report;
		$l10n = $this->mailL10n(owner: $run->owner);
		$subject = (string)($run->export['subject'] ?? self::rendered(l10n: $l10n, text: 'Scheduled report "%s"', parameters: [$report->getName()]));

		$emailTemplate = $this->emailTemplate(run: $run, subject: $subject);
		$message = $this->mailer->createMessage();
		$message->setTo($recipients);
		$message->setSubject($subject);
		$message->useTemplate($emailTemplate);
		$message->setFrom($this->resolveFromAddress());
		$this->attachUnlessOversize(message: $message, run: $run);

		return $message;
	}//end composeEmail()

	/**
	 * Attach the export to the email, unless it is too large to send (the body then says where it was saved).
	 *
	 * @param \OCP\Mail\IMessage   $message The email.
	 * @param ScheduledReportRun $run     The run.
	 *
	 * @return void
	 */
	private function attachUnlessOversize(\OCP\Mail\IMessage $message, ScheduledReportRun $run): void {
		if ($this->isOversize(run: $run) === true) {
			return;
		}

		$attachment = $this->mailer->createAttachment(
			$run->bytes(),
			$run->filename,
			$this->mimeTypeFor(format: $run->report->getFormat())
		);
		$message->attach($attachment);
	}//end attachUnlessOversize()

	/**
	 * The email template of a run: the report name as heading and the body lines.
	 *
	 * @param ScheduledReportRun $run     The run.
	 * @param string             $subject The email subject.
	 *
	 * @return \OCP\Mail\IEMailTemplate
	 */
	private function emailTemplate(ScheduledReportRun $run, string $subject): \OCP\Mail\IEMailTemplate {
		$emailTemplate = $this->mailer->createEMailTemplate('openregister.scheduledReportDelivery', []);
		$emailTemplate->setSubject($subject);
		$emailTemplate->addHeader();
		$emailTemplate->addHeading($run->report->getName());
		foreach ($this->emailBodyLines(run: $run) as $line) {
			$emailTemplate->addBodyText($line);
		}

		$emailTemplate->addFooter();
		return $emailTemplate;
	}//end emailTemplate()

	/**
	 * The email body lines, with a note on where an oversize export was saved instead.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return array<int,string>
	 */
	private function emailBodyLines(ScheduledReportRun $run): array {
		$l10n = $this->mailL10n(owner: $run->owner);
		$bodyLines = ($run->export['lines'] ?? null);
		if (is_array($bodyLines) === false) {
			$bodyLines = $this->buildEmailBodyLines(report: $run->report, rowCount: $run->export['rowCount'], l10n: $l10n);
		}

		if ($this->isOversize(run: $run) === true) {
			$bodyLines[] = $this->oversizeNotice(run: $run, l10n: $l10n);
		}

		return $bodyLines;
	}//end emailBodyLines()

	/**
	 * The body line that says an export was too large to attach and where it was saved instead.
	 *
	 * @param ScheduledReportRun $run  The run.
	 * @param IL10N|null         $l10n The owner's language.
	 *
	 * @return string
	 */
	private function oversizeNotice(ScheduledReportRun $run, ?IL10N $l10n): string {
		return self::rendered(
			l10n: $l10n,
			text: self::OVERSIZE_NOTICE,
			parameters: [
				$this->humanFileSize(bytes: strlen($run->bytes())),
				(string)(int)(self::MAX_EMAIL_ATTACHMENT_BYTES / 1024 / 1024),
				trim((string)($run->report->getDeliveryFolder() ?? 'Reports/'), '/'),
				'/' . $run->filename,
			]
		);
	}//end oversizeNotice()

	/**
	 * Resolve the email recipients for a report: the explicitly configured
	 * list, or — when empty — the owner's own Nextcloud email address. An
	 * owner with no email on file and no explicit recipients resolves to no
	 * recipients at all (the caller treats that as an email-leg failure).
	 *
	 * @param ScheduledReportRun $run The run: its report and owner.
	 *
	 * @return array<string,string> Email address => display name, ready for `IMessage::setTo()`.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	private function resolveRecipients(ScheduledReportRun $run): array {
		$owner = $run->owner;
		$configured = $run->report->getRecipientsArray();
		if (count($configured) > 0) {
			return $this->configuredRecipients(run: $run, configured: $configured);
		}

		$ownerEmail = $owner->getEMailAddress();
		if ($ownerEmail === null || $ownerEmail === '') {
			return [];
		}

		return [$ownerEmail => $owner->getDisplayName()];
	}//end resolveRecipients()

	/**
	 * The configured recipients, with `@admins` expanded to the administrators' addresses.
	 *
	 * What the expansion left out is kept on the run, for the run record.
	 *
	 * @param ScheduledReportRun $run        The run.
	 * @param array<int, string> $configured The configured recipients.
	 *
	 * @return array<string,string> Email address => display name.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-report-can-go-to-all-administrators
	 */
	private function configuredRecipients(ScheduledReportRun $run, array $configured): array {
		if ($this->adminRecipients !== null) {
			$expanded = $this->adminRecipients->expand(configured: $configured, cap: self::MAX_RECIPIENTS);
			$run->recipientNotes = $expanded['notes'];
			return $expanded['recipients'];
		}

		$map = [];
		foreach ($configured as $email) {
			if ($email !== AdminRecipientExpander::TOKEN) {
				$map[$email] = $email;
			}
		}

		return $map;
	}//end configuredRecipients()

	/**
	 * Build the delivery email's body text lines: register/schema, period, row count.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param int $rowCount The exported row count.
	 * @param IL10N|null $l10n The owner's translator; null writes the English source.
	 *
	 * @return string[]
	 */
	private function buildEmailBodyLines(ScheduledReportInterface&Entity $report, int $rowCount, ?IL10N $l10n = null): array {
		$lines = [];
		$lines[] = self::deliveredLine(l10n: $l10n, rowCount: $rowCount, reportName: (string)$report->getName());

		$lines[] = $this->sourceLine(report: $report, l10n: $l10n);
		$lines[] = self::rendered(l10n: $l10n, text: 'Schedule: %s.', parameters: [(string)($report->getScheduleType() ?? 'daily')]);

		return $lines;
	}//end buildEmailBodyLines()

	/**
	 * The email's source line: the register and the schema, or all schemas.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param IL10N|null      $l10n   The owner's translator; null writes the English source.
	 *
	 * @return string The rendered line.
	 */
	private function sourceLine(ScheduledReportInterface&Entity $report, ?IL10N $l10n): string {
		$schemaName = $this->schemaName(report: $report);
		if ($schemaName === null) {
			$schemaName = self::rendered(l10n: $l10n, text: 'all schemas', parameters: []);
		}

		return self::rendered(
			l10n: $l10n,
			text: 'Source: %1$s / %2$s.',
			parameters: [(string)$this->registerName(report: $report), (string)$schemaName]
		);
	}//end sourceLine()

	/**
	 * The title of a report's register, or `register <id>` when it has none or cannot be loaded.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return string
	 */
	private function registerName(ScheduledReportInterface&Entity $report): string {
		try {
			$register = $this->registerMapper->find($report->getRegisterId(), _rbac: false, _multitenancy: false);
			return ($register->getTitle() ?? ('register ' . (string) $report->getRegisterId()));
		} catch (\Throwable $e) {
			return ('register ' . (string) $report->getRegisterId());
		}
	}//end registerName()

	/**
	 * The title of a report's schema, `schema <id>` when it has none or cannot be loaded, or null for all schemas.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 *
	 * @return string|null
	 */
	private function schemaName(ScheduledReportInterface&Entity $report): ?string {
		if ($report->getSchemaId() === null) {
			return null;
		}

		try {
			$schema = $this->schemaMapper->find($report->getSchemaId(), _rbac: false, _multitenancy: false);
			return ($schema->getTitle() ?? ('schema ' . (string) $report->getSchemaId()));
		} catch (\Throwable $e) {
			return ('schema ' . (string) $report->getSchemaId());
		}
	}//end schemaName()

	/**
	 * The translator for the delivery mail: the app's strings in the owner's own language.
	 *
	 * The mail goes out from a background job, where no request language exists,
	 * so the language is the owner's setting. Null without a factory, or when it
	 * fails: the mail then goes out in English rather than not at all.
	 *
	 * @param IUser $owner The report owner the mail is written for.
	 *
	 * @return IL10N|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-provided-capabilities/tasks.md#2.5
	 */
	private function mailL10n(IUser $owner): ?IL10N {
		if ($this->l10nFactory === null) {
			return null;
		}

		try {
			return $this->l10nFactory->get('openregister', $this->l10nFactory->getUserLanguage($owner));
		} catch (\Throwable $e) {
			return null;
		}
	}//end mailL10n()

	/**
	 * A mail string in the translator's language, or the English source without one.
	 *
	 * @param IL10N|null         $l10n       The translator.
	 * @param string             $text       The English source, with printf placeholders.
	 * @param array<int, string> $parameters The values.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-provided-capabilities/tasks.md#2.5
	 */
	private static function rendered(?IL10N $l10n, string $text, array $parameters): string {
		if ($l10n !== null) {
			return (string)$l10n->t($text, $parameters);
		}

		return vsprintf($text, $parameters);
	}//end rendered()

	/**
	 * The mail's line saying how many rows the report delivered, in the translator's language,
	 * or the English source without one.
	 *
	 * @param IL10N|null $l10n       The translator.
	 * @param int        $rowCount   The exported row count.
	 * @param string     $reportName The report's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-provided-capabilities/tasks.md#2.5
	 */
	private static function deliveredLine(?IL10N $l10n, int $rowCount, string $reportName): string {
		if ($l10n !== null) {
			return (string)$l10n->n(
				'Your scheduled report "%s" ran and delivered %n row.',
				'Your scheduled report "%s" ran and delivered %n rows.',
				$rowCount,
				[$reportName]
			);
		}

		$form = 'Your scheduled report "%s" ran and delivered %n rows.';
		if ($rowCount === 1) {
			$form = 'Your scheduled report "%s" ran and delivered %n row.';
		}

		return sprintf(str_replace('%n', (string)$rowCount, $form), $reportName);
	}//end deliveredLine()

	/**
	 * Resolve the instance's default outgoing mail sender, mirroring
	 * `FlowActionService::runEmail()`'s `mail_from_address`/`mail_domain`
	 * system-config pattern.
	 *
	 * @return array<string,string>
	 */
	private function resolveFromAddress(): array {
		$from = $this->config->getSystemValue('mail_from_address', 'no-reply');
		$domain = $this->config->getSystemValue('mail_domain', 'localhost');

		return [$from . '@' . $domain => 'OpenRegister'];
	}//end resolveFromAddress()

	/**
	 * MIME type for an export format's attachment.
	 *
	 * @param string|null $format csv|excel|pdf.
	 *
	 * @return string
	 */
	private function mimeTypeFor(?string $format): string {
		return match ($format) {
			'csv' => 'text/csv',
			'pdf' => 'application/pdf',
			default => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		};
	}//end mimeTypeFor()

	/**
	 * Human-readable byte size, e.g. "12.3MB".
	 *
	 * @param int $bytes The byte count.
	 *
	 * @return string
	 */
	private function humanFileSize(int $bytes): string {
		if ($bytes >= 1048576) {
			return sprintf('%.1fMB', ($bytes / 1048576));
		}

		if ($bytes >= 1024) {
			return sprintf('%.1fKB', ($bytes / 1024));
		}

		return sprintf('%dB', $bytes);
	}//end humanFileSize()

	/**
	 * Persist that a run delivered everything it was asked to.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param string|null     $note   What the run record says beside the status, or null.
	 *
	 * @return void
	 */
	private function markSucceeded(ScheduledReportInterface&Entity $report, ?string $note = null): void {
		$report->setLastStatus('success');
		$report->setLastError($note);
		$this->saveOutcome(report: $report);
	}//end markSucceeded()

	/**
	 * Persist that a run failed: nothing was delivered.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param string|null     $error  The failure reason.
	 *
	 * @return void
	 */
	private function markFailed(ScheduledReportInterface&Entity $report, ?string $error): void {
		$report->setLastStatus('failed');
		$report->setLastError($error);
		$this->saveOutcome(report: $report);
	}//end markFailed()

	/**
	 * Persist that the Files leg delivered but the email leg failed.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param string|null     $error  Why the email leg failed.
	 *
	 * @return void
	 */
	private function markEmailFailed(ScheduledReportInterface&Entity $report, ?string $error): void {
		$report->setLastStatus('email_failed');
		$report->setLastError($error);
		$this->saveOutcome(report: $report);
	}//end markEmailFailed()

	/**
	 * Stamp and persist the outcome already set on the report; a failure to
	 * persist is logged, never thrown.
	 *
	 * @param ScheduledReportInterface&Entity $report The report, carrying its status and error.
	 *
	 * @return void
	 */
	private function saveOutcome(ScheduledReportInterface&Entity $report): void {
		$report->setLastRunAt(new DateTime());
		$report->setUpdatedAt(new DateTime());

		try {
			if ($report instanceof ScheduledReport === false) {
				throw new \LogicException('Only a stored scheduled report can be persisted.');
			}

			$this->mapper->update(entity: $report);
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[ScheduledReportService] Failed to persist run outcome',
				context: ['file' => __FILE__, 'line' => __LINE__, 'reportId' => $report->getId(), 'error' => $e->getMessage()]
			);
		}
	}//end saveOutcome()

	/**
	 * Notify the report owner that a run failed.
	 *
	 * @param ScheduledReportInterface&Entity $report The report.
	 * @param string|null     $reason The failure reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	private function notifyFailed(ScheduledReportInterface&Entity $report, ?string $reason): void {
		$this->notifyOwner(
			report: $report,
			notice: new ScheduledReportNotice(
				subject: 'scheduled_report_failed',
				parameters: [
					'reportId' => $report->getId(),
					'reportName' => $report->getName(),
					'reason' => ($reason ?? 'Unknown error'),
				]
			)
		);
	}//end notifyFailed()

	/**
	 * Notify the report owner that a run delivered. `mode` and `emailFailureReason` are
	 * optional subject parameters so `Notifier` can render email-aware wording without a
	 * new notification subject.
	 *
	 * @param ScheduledReportRun $run The run: its report, delivered filename, and the email leg's failure
	 *                                reason (set when Files succeeded but the email leg failed, mode `both`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	private function notifyDelivered(ScheduledReportRun $run): void {
		$report = $run->report;
		$this->notifyOwner(
			report: $report,
			notice: new ScheduledReportNotice(subject: 'scheduled_report_delivered', parameters: self::deliveredParameters(run: $run))
		);
	}//end notifyDelivered()

	/**
	 * The parameters of the delivered notification.
	 *
	 * @param ScheduledReportRun $run The run.
	 *
	 * @return array<string, mixed> The notification parameters.
	 */
	private static function deliveredParameters(ScheduledReportRun $run): array {
		$report = $run->report;
		return [
			'reportId' => $report->getId(),
			'reportName' => $report->getName(),
			'folder' => $report->getDeliveryFolder(),
			'filename' => $run->filename,
			'mode' => ($report->getDeliveryMode() ?? 'files'),
			'emailFailureReason' => $run->emailFailureReason,
		];
	}//end deliveredParameters()

	/**
	 * Send the report owner a notification; a failure to notify is logged, never thrown.
	 *
	 * @param ScheduledReportInterface&Entity       $report The report.
	 * @param ScheduledReportNotice $notice The notification subject and its parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	private function notifyOwner(ScheduledReportInterface&Entity $report, ScheduledReportNotice $notice): void {
		$ownerUid = $report->getOwner();
		if ($ownerUid === null) {
			return;
		}

		try {
			$this->sendNotice(report: $report, notice: $notice);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[ScheduledReportService] Failed to send outcome notification',
				context: ['file' => __FILE__, 'line' => __LINE__, 'reportId' => $report->getId(), 'error' => $e->getMessage()]
			);
		}
	}//end notifyOwner()

	/**
	 * Send a notice to the report owner's notifications.
	 *
	 * @param ScheduledReportInterface&Entity       $report The report, which has an owner.
	 * @param ScheduledReportNotice $notice The subject and its parameters.
	 *
	 * @return void
	 */
	private function sendNotice(ScheduledReportInterface&Entity $report, ScheduledReportNotice $notice): void {
		$notification = $this->ownerServices->notificationManager->createNotification();
		$notification->setApp('openregister')
			->setUser((string)$report->getOwner())
			->setDateTime(new DateTime())
			->setObject(type: 'scheduled_report', id: (string)$report->getId())
			->setSubject(subject: $notice->subject, parameters: $notice->parameters);

		$this->ownerServices->notificationManager->notify($notification);
	}//end sendNotice()

	/**
	 * The fixed tables, read once per process from scheduled-report-tables.json beside this class.
	 *
	 * `nullableUpdateFields` are the fields an update may set to null explicitly (any other field
	 * keeps its stored value on null); `periodSeconds` the elapsed-period threshold in seconds per
	 * schedule type, `daily` being the fallback.
	 *
	 * @return array<string, array<mixed>> The tables, keyed `nullableUpdateFields` and `periodSeconds`.
	 */
	private static function tables(): array {
		static $tables = null;
		if ($tables === null) {
			$tables = json_decode((string) file_get_contents(__DIR__ . '/scheduled-report-tables.json'), true, 3, JSON_THROW_ON_ERROR);
		}

		return $tables;
	}//end tables()
}//end class
