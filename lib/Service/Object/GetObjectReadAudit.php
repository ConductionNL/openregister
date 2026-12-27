<?php

/**
 * GetObjectReadAudit — registers reads on the audit trail and reads the trail back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Registers an object read on the audit trail and reads an object's trail back.
 *
 * Split out of {@see GetObject}.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class GetObjectReadAudit
{
    /**
     * Constructor.
     *
     * @param AuditTrailMapperInterface $auditTrailMapper Audit trail mapper for logs.
     * @param ReadHistoryInterface      $readHistory      The one read registration (audit trail and AVG log).
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function __construct(
        private readonly AuditTrailMapperInterface $auditTrailMapper,
        private readonly ReadHistoryInterface $readHistory
    ) {
    }//end __construct()

    /**
     * Whether reads of a schema's objects go on the audit trail: unless the schema sets `x-openregister-audit-reads: false`.
     *
     * @param Schema|null $schema The schema, when known.
     *
     * @return bool
     *
     * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
     */
    public function auditsReads(?Schema $schema): bool
    {
        if ($schema === null) {
            return true;
        }

        return (($schema->getConfiguration() ?? [])[Schema::AUDIT_READS_ANNOTATION] ?? true) !== false;
    }//end auditsReads()

    /**
     * Register a read on the audit trail and attach the audit row as the object's last log.
     *
     * An unaudited load (the per-call opt-out, or a schema that does not audit reads)
     * registers nothing.
     *
     * @param ObjectEntity $object The object read.
     * @param bool         $audit  False when this load must not be audited.
     *
     * @return ObjectEntity The object
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function withReadRegistered(ObjectEntity $object, bool $audit): ObjectEntity
    {
        if ($audit === false) {
            return $object;
        }

        $log = $this->readHistory->registerAuditRead(object: $object);
        if ($log !== null) {
            $object->setLastLog($log->jsonSerialize());
        }

        return $object;
    }//end withReadRegistered()

    /**
     * Find the whole history of an object, newest first.
     *
     * @param ObjectEntity $object        The object to find logs for
     * @param array|null   $filters       Additional filters to apply
     *
     * @return \OCA\OpenRegister\Db\AuditTrail[] Array of log entries
     *
     * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Boolean flags required for flexible API filtering
     *
     * @spec openspec/specs/object-lifecycle/spec.md
     */
    public function findLogs(
        ObjectEntity $object,
        ?array $filters=[],
    ): array {
        // The uuid is the only identity an object keeps across a move: register,
        // schema and numeric id all belong to the table it lives in now.
        unset($filters['object'], $filters['register'], $filters['schema']);
        $filters['object_uuid'] = $object->getUuid();

        return $this->auditTrailMapper->findTrail(query: ListQuery::unbounded(filters: $filters, sort: ['created' => 'DESC']));
    }//end findLogs()
}//end class
