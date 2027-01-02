<?php

/**
 * Tests for the parameter bundles that keep five Service constructors within four parameters.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Refactoring without behaviour change: the bundles only carry collaborators.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ActionCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\OwnedWebhookOwners;
use OCA\OpenRegister\Service\RetentionRuntime;
use OCA\OpenRegister\Service\ScheduledReportExporters;
use OCA\OpenRegister\Service\ScheduledReportKinds;
use OCA\OpenRegister\Service\ScheduledReportMail;
use OCA\OpenRegister\Service\SettingsPlatform;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each bundle hands back exactly the collaborators it was given, and the optional
 * report kinds keep the defaults the flat parameters had.
 */
class ServiceParameterBundlesTest extends TestCase
{

    /**
     * The webhook owners bundle carries the user manager, the action check and the webhook store.
     *
     * @return void
     */
    public function testOwnedWebhookOwnersCarriesItsCollaborators(): void
    {
        $users      = $this->createMock(IUserManager::class);
        $actionAuth = $this->createMock(ActionCheckInterface::class);
        $webhooks   = $this->createMock(WebhookMapperInterface::class);

        $owners = new OwnedWebhookOwners(users: $users, actionAuth: $actionAuth, webhooks: $webhooks);

        self::assertSame($users, $owners->users);
        self::assertSame($actionAuth, $owners->actionAuth);
        self::assertSame($webhooks, $owners->webhooks);

    }//end testOwnedWebhookOwnersCarriesItsCollaborators()


    /**
     * The retention runtime carries the user session and the logger.
     *
     * @return void
     */
    public function testRetentionRuntimeCarriesItsCollaborators(): void
    {
        $session = $this->createMock(IUserSession::class);
        $logger  = $this->createMock(LoggerInterface::class);

        $runtime = new RetentionRuntime(userSession: $session, logger: $logger);

        self::assertSame($session, $runtime->userSession);
        self::assertSame($logger, $runtime->logger);

    }//end testRetentionRuntimeCarriesItsCollaborators()


    /**
     * The report mail bundle carries the mailer and the configuration.
     *
     * @return void
     */
    public function testScheduledReportMailCarriesItsCollaborators(): void
    {
        $mailer = $this->createMock(IMailer::class);
        $config = $this->createMock(IConfig::class);

        $mail = new ScheduledReportMail(mailer: $mailer, config: $config);

        self::assertSame($mailer, $mail->mailer);
        self::assertSame($config, $mail->config);

    }//end testScheduledReportMailCarriesItsCollaborators()


    /**
     * The settings platform carries the configuration, the logger and the database.
     *
     * @return void
     */
    public function testSettingsPlatformCarriesItsCollaborators(): void
    {
        $config = $this->createMock(IConfig::class);
        $logger = $this->createMock(LoggerInterface::class);
        $db     = $this->createMock(IDBConnection::class);

        $platform = new SettingsPlatform(config: $config, logger: $logger, db: $db);

        self::assertSame($config, $platform->config);
        self::assertSame($logger, $platform->logger);
        self::assertSame($db, $platform->db);

    }//end testSettingsPlatformCarriesItsCollaborators()


    /**
     * Both report kinds default to none, as the flat optional parameters did.
     *
     * @return void
     */
    public function testScheduledReportKindsDefaultToNone(): void
    {
        $kinds = new ScheduledReportKinds();

        self::assertNull($kinds->connectionReports);
        self::assertNull($kinds->templateReports);

    }//end testScheduledReportKindsDefaultToNone()


    /**
     * The exporters expose the kinds they were given under the names the report service reads.
     *
     * @return void
     */
    public function testExportersExposeTheGivenReportKinds(): void
    {
        $connections = $this->createMock(ConnectionHealthReportInterface::class);
        $templates   = $this->createMock(ScheduledTemplateReportInterface::class);

        $exporters = new ScheduledReportExporters(
            exportService: $this->createMock(ExportService::class),
            kinds: new ScheduledReportKinds(connectionReports: $connections, templateReports: $templates)
        );

        self::assertSame($connections, $exporters->connectionReports);
        self::assertSame($templates, $exporters->templateReports);

    }//end testExportersExposeTheGivenReportKinds()


    /**
     * Without kinds the exporters expose neither report kind.
     *
     * @return void
     */
    public function testExportersWithoutKindsExposeNeither(): void
    {
        $exporters = new ScheduledReportExporters(exportService: $this->createMock(ExportService::class));

        self::assertNull($exporters->connectionReports);
        self::assertNull($exporters->templateReports);
        self::assertNull($exporters->profileService);
        self::assertNull($exporters->exportRuns);

    }//end testExportersWithoutKindsExposeNeither()
}//end class
