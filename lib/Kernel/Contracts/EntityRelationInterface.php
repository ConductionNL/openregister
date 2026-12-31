<?php
/**
 * EntityRelationInterface: what listeners read of an entity relation row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTime;
use JsonSerializable;

/**
 * An entity relation: one detected entity (a person, an address ...) found in a
 * file, an object or an e-mail, with the decision recorded about it.
 *
 * Implemented by \OCA\OpenRegister\Db\EntityRelation. The relation decision event
 * carries this read interface instead of the Core entity (events name Kernel types
 * only). The column accessors are served by Nextcloud's Entity::__call, so they
 * are listed as tags here.
 *
 * @method int|null getId()
 * @method int getEntityId()
 * @method string|null getRole()
 * @method int|null getFileId()
 * @method int|null getObjectId()
 * @method string|null getRegisterId()
 * @method string|null getSchemaId()
 * @method int|null getEmailId()
 * @method string|null getObjectUuid()
 * @method array|null getBases()
 * @method bool getSkipAnonymization()
 * @method int|null getPage()
 * @method array|null getBox()
 * @method float getConfidence()
 * @method string getDetectionMethod()
 * @method void setEntityId(int $entityId)
 * @method void setChunkId(int $chunkId)
 * @method void setFileId(?int $fileId)
 * @method void setPositionStart(int $positionStart)
 * @method void setPositionEnd(int $positionEnd)
 * @method void setConfidence(float $confidence)
 * @method void setDetectionMethod(string $detectionMethod)
 * @method void setPage(?int $page)
 * @method void setBox(?array $box)
 * @method void setCreatedAt(DateTime $createdAt)
 * @method string|null getDecisionUuid()
 * @method string|null getPolicyMatch()
 * @method DateTime getCreatedAt()
 * @method void setBases(?array $bases)
 * @method void setSkipAnonymization(bool $skipAnonymization)
 * @method string getRedactionDecision()
 * @method void setRedactionDecision(string $redactionDecision)
 * @method void setDecidedBy(?string $decidedBy)
 * @method void setDecidedAt(?DateTime $decidedAt)
 * @method string|null getCapacityApplied()
 * @method void setCapacityApplied(?string $capacityApplied)
 * @method void setCapacityConfirmedBy(?string $capacityConfirmedBy)
 * @method void setCapacityConfirmedAt(?DateTime $capacityConfirmedAt)
 */
interface EntityRelationInterface extends JsonSerializable {
	/**
	 * Nobody decided yet.
	 */
	public const DECISION_UNDECIDED = 'undecided';

	/**
	 * The value is redacted.
	 */
	public const DECISION_REDACT = 'redact';

	/**
	 * The value is released.
	 */
	public const DECISION_RELEASE = 'release';

	/**
	 * Every redaction decision.
	 *
	 * @var list<string>
	 */
	public const DECISIONS = [self::DECISION_UNDECIDED, self::DECISION_REDACT, self::DECISION_RELEASE];
}//end interface
