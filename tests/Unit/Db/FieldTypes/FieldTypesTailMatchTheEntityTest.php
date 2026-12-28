<?php

/**
 * The remaining field-type maps register exactly the types their entity declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\FieldTypes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FieldTypes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Configuration\ConfigurationFieldTypes;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLink\ContactLinkFieldTypes;
use OCA\OpenRegister\Db\ContentReport;
use OCA\OpenRegister\Db\ContentReport\ContentReportFieldTypes;
use OCA\OpenRegister\Db\Endpoint;
use OCA\OpenRegister\Db\Endpoint\EndpointFieldTypes;
use OCA\OpenRegister\Db\EndpointLog;
use OCA\OpenRegister\Db\EndpointLog\EndpointLogFieldTypes;
use OCA\OpenRegister\Db\ErasurePreview;
use OCA\OpenRegister\Db\ErasurePreview\ErasurePreviewFieldTypes;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ExportProfile\ExportProfileFieldTypes;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShare\FederatedShareFieldTypes;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunFieldTypes;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\HandoffQueueEntry\HandoffQueueEntryFieldTypes;
use OCA\OpenRegister\Db\JobRun;
use OCA\OpenRegister\Db\JobRun\JobRunFieldTypes;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\Mapping\MappingFieldTypes;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelation\ObjectRelationFieldTypes;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Organisation\OrganisationFieldTypes;
use OCA\OpenRegister\Db\ProcessingLogEntry;
use OCA\OpenRegister\Db\ProcessingLogEntry\ProcessingLogEntryFieldTypes;
use OCA\OpenRegister\Db\ProcessingPurpose;
use OCA\OpenRegister\Db\ProcessingPurpose\ProcessingPurposeFieldTypes;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRun\SchemaRunFieldTypes;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFieldTypes;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\Source\SourceFieldTypes;
use OCA\OpenRegister\Db\SubjectExport;
use OCA\OpenRegister\Db\SubjectExport\SubjectExportFieldTypes;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\Task\TaskFieldTypes;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequence\TaskSequenceFieldTypes;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\Verwerkingsactiviteit\VerwerkingsactiviteitFieldTypes;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\Webhook\WebhookFieldTypes;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogFieldTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each map is the entity's column list moved out of its constructor: a field
 * the entity does not declare, or a type the entity layer does not know, would
 * break the insert or the hydration of that row.
 */
class FieldTypesTailMatchTheEntityTest extends TestCase
{
    private const KNOWN_TYPES = ['string', 'json', 'datetime', 'boolean', 'integer', 'float', 'blob', 'bigint', 'smallint', 'text'];

    /**
     * @return array<string, array{0: class-string, 1: array<string, string>}>
     */
    public static function maps(): array
    {
        return [
            'Configuration' => [Configuration::class, ConfigurationFieldTypes::types()],
            'ContactLink' => [ContactLink::class, ContactLinkFieldTypes::types()],
            'ContentReport' => [ContentReport::class, ContentReportFieldTypes::types()],
            'Endpoint' => [Endpoint::class, EndpointFieldTypes::types()],
            'EndpointLog' => [EndpointLog::class, EndpointLogFieldTypes::types()],
            'ErasurePreview' => [ErasurePreview::class, ErasurePreviewFieldTypes::types()],
            'ExportProfile' => [ExportProfile::class, ExportProfileFieldTypes::types()],
            'FederatedShare' => [FederatedShare::class, FederatedShareFieldTypes::types()],
            'FlowRun' => [FlowRun::class, FlowRunFieldTypes::types()],
            'HandoffQueueEntry' => [HandoffQueueEntry::class, HandoffQueueEntryFieldTypes::types()],
            'JobRun' => [JobRun::class, JobRunFieldTypes::types()],
            'Mapping' => [Mapping::class, MappingFieldTypes::types()],
            'ObjectRelation' => [ObjectRelation::class, ObjectRelationFieldTypes::types()],
            'Organisation' => [Organisation::class, OrganisationFieldTypes::types()],
            'ProcessingLogEntry' => [ProcessingLogEntry::class, ProcessingLogEntryFieldTypes::types()],
            'ProcessingPurpose' => [ProcessingPurpose::class, ProcessingPurposeFieldTypes::types()],
            'SchemaRun' => [SchemaRun::class, SchemaRunFieldTypes::types()],
            'SearchTrail' => [SearchTrail::class, SearchTrailFieldTypes::types()],
            'Source' => [Source::class, SourceFieldTypes::types()],
            'SubjectExport' => [SubjectExport::class, SubjectExportFieldTypes::types()],
            'Task' => [Task::class, TaskFieldTypes::types()],
            'TaskSequence' => [TaskSequence::class, TaskSequenceFieldTypes::types()],
            'Verwerkingsactiviteit' => [Verwerkingsactiviteit::class, VerwerkingsactiviteitFieldTypes::types()],
            'Webhook' => [Webhook::class, WebhookFieldTypes::types()],
            'WebhookLog' => [WebhookLog::class, WebhookLogFieldTypes::types()],
        ];
    }

    #[DataProvider('maps')]
    public function testEveryMappedFieldIsADeclaredPropertyOfAKnownType(string $entityClass, array $types): void
    {
        $this->assertNotSame([], $types);

        $undeclared = [];
        $unknown    = [];
        foreach ($types as $field => $type) {
            if (property_exists($entityClass, $field) === false) {
                $undeclared[] = $field;
            }

            if (in_array($type, self::KNOWN_TYPES, true) === false) {
                $unknown[] = $field.':'.$type;
            }
        }

        $this->assertSame([], $undeclared, 'mapped fields without a property on '.$entityClass);
        $this->assertSame([], $unknown, 'mapped fields with a type the entity layer does not know');
    }

    #[DataProvider('maps')]
    public function testANewEntityRegistersExactlyTheMappedTypes(string $entityClass, array $types): void
    {
        $registered = (new $entityClass())->getFieldTypes();

        foreach ($types as $field => $type) {
            $this->assertArrayHasKey($field, $registered);
            $this->assertSame($type, $registered[$field], $entityClass.'::'.$field);
        }
    }
}
