<?php

/**
 * Unit tests for MailContent.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use Error;
use OCA\OpenRegister\Kernel\Contracts\MailObjectBinding;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\MailContent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\MailObjectBinding::class)]
final class MailContentTest extends TestCase {

	public function testSubjectAndBodyAreKeptAndTheOptionalPartsDefaultToNull(): void {
		$content = new MailContent('Your request was received', 'We will get back to you.');

		$this->assertSame('Your request was received', $content->subject);
		$this->assertSame('We will get back to you.', $content->body);
		$this->assertNull($content->unsubscribe);
		$this->assertNull($content->object);
	}//end testSubjectAndBodyAreKeptAndTheOptionalPartsDefaultToNull()

	public function testTheUnsubscribeMaterialAndTheObjectBindingAreCarried(): void {
		$binding     = new MailObjectBinding('0b1f9c52-1111-4222-8333-444455556666', 7, 3, 'alice');
		$unsubscribe = ['url' => 'https://example.test/unsubscribe/abc', 'mailto' => 'unsubscribe@example.test'];

		$content = new MailContent('Subject', 'Body', $unsubscribe, $binding);

		$this->assertSame($unsubscribe, $content->unsubscribe);
		$this->assertSame($binding, $content->object);
	}//end testTheUnsubscribeMaterialAndTheObjectBindingAreCarried()

	public function testTheContentCannotBeChangedAfterItIsBuilt(): void {
		$content = new MailContent('Subject', 'Body');

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$content->subject = 'Other';
	}//end testTheContentCannotBeChangedAfterItIsBuilt()
}//end class
