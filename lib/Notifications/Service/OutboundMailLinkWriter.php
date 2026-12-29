<?php

/**
 * OutboundMailLinkWriter: the email link of a mail the app sent from an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service;

use DateTime;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\RfcMessageIdColumn;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\MailObjectBinding;
use OCA\OpenRegister\Kernel\Contracts\OutboundMailLinkRecorderInterface;

/**
 * Writes an `outbound` link with the minted `Message-ID`, so a reply to the
 * sent mail resolves onto the object by its `In-Reply-To`.
 *
 * A sent mail has no Mail app message: the account and message ids are 0 and
 * the uid is the `Message-ID`, which keeps the row unique per message.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class OutboundMailLinkWriter implements OutboundMailLinkRecorderInterface {

	/**
	 * Constructor.
	 *
	 * @param EmailLinkMapperInterface $links The email links.
	 */
	public function __construct(
		private readonly EmailLinkMapperInterface $links,
	) {
	}//end __construct()

	/**
	 * Record one sent mail on its object.
	 *
	 * @param MailObjectBinding $object       The object it was sent from.
	 * @param string            $rfcMessageId The minted `Message-ID`, with its angle brackets.
	 * @param string            $subject      The subject.
	 * @param string            $recipient    The recipient's display name or address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	#[\Override]
	public function record(MailObjectBinding $object, string $rfcMessageId, string $subject, string $recipient): void {
		$link = $this->linkOn(object: $object);
		$link->setMailAccountId(0);
		$link->setMailMessageId(0);
		$link->setMailMessageUid($rfcMessageId);
		$link->setRfcMessageId(RfcMessageIdColumn::storable(messageId: $rfcMessageId));
		$link->setSubject(mb_substr($subject, 0, 512));
		$link->setMetadata((string) json_encode(['direction' => EmailLink::DIRECTION_OUTBOUND, 'recipientName' => $recipient]));

		$this->links->insert(entity: $link);
	}//end record()

	/**
	 * A new outbound link on an object, dated now, without the message's own fields.
	 *
	 * @param MailObjectBinding $object The object it was sent from.
	 *
	 * @return EmailLink The unsaved link.
	 */
	private function linkOn(MailObjectBinding $object): EmailLink {
		$now  = new DateTime();
		$link = new EmailLink();
		$link->setObjectUuid($object->objectUuid);
		$link->setRegisterId($object->registerId);
		if ($object->schemaId !== null) {
			$link->setSchemaId($object->schemaId);
		}

		$link->setDirection(EmailLink::DIRECTION_OUTBOUND);
		$link->setMailDate($now);
		$link->setLinkedBy($object->linkedBy);
		$link->setLinkedAt($now);

		return $link;
	}//end linkOn()
}//end class
