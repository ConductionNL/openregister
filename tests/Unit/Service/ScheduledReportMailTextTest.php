<?php

/**
 * Tests for the strings of a scheduled report's delivery mail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ScheduledReportMailText;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The mail's strings go through the owner's translator, or are written in English without one.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
final class ScheduledReportMailTextTest extends TestCase {

	/**
	 * Without a translator a line is the English source with its values filled in.
	 *
	 * @return void
	 */
	public function testALineWithoutATranslatorIsTheEnglishSource(): void {
		$text = new ScheduledReportMailText(l10n: null);

		$this->assertSame(expected: 'Source: Zaken / all schemas.', actual: $text->line(text: 'Source: %1$s / %2$s.', parameters: ['Zaken', 'all schemas']));
		$this->assertSame(expected: 'all schemas', actual: $text->line(text: 'all schemas', parameters: []));
	}//end testALineWithoutATranslatorIsTheEnglishSource()

	/**
	 * With a translator a line is what the translator gives for the source and its values.
	 *
	 * @return void
	 */
	public function testALineWithATranslatorIsTranslated(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->once())->method('t')
			->with('Schedule: %s.', ['weekly'])
			->willReturn('Planning: wekelijks.');

		$this->assertSame(expected: 'Planning: wekelijks.', actual: (new ScheduledReportMailText(l10n: $l10n))->line(text: 'Schedule: %s.', parameters: ['weekly']));
	}//end testALineWithATranslatorIsTranslated()

	/**
	 * Without a translator the delivered line takes the singular for one row and the plural otherwise.
	 *
	 * @return void
	 */
	public function testTheDeliveredLineInEnglishPicksSingularOrPlural(): void {
		$text = new ScheduledReportMailText(l10n: null);

		$this->assertSame(expected: 'Your scheduled report "Zaken" ran and delivered 1 row.', actual: $text->delivered(rowCount: 1, reportName: 'Zaken'));
		$this->assertSame(expected: 'Your scheduled report "Zaken" ran and delivered 0 rows.', actual: $text->delivered(rowCount: 0, reportName: 'Zaken'));
		$this->assertSame(expected: 'Your scheduled report "Zaken" ran and delivered 12 rows.', actual: $text->delivered(rowCount: 12, reportName: 'Zaken'));
	}//end testTheDeliveredLineInEnglishPicksSingularOrPlural()

	/**
	 * With a translator the delivered line is the translator's plural for the count and the report name.
	 *
	 * @return void
	 */
	public function testTheDeliveredLineWithATranslatorUsesItsPlural(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->expects($this->once())->method('n')
			->with(
				'Your scheduled report "%s" ran and delivered %n row.',
				'Your scheduled report "%s" ran and delivered %n rows.',
				3,
				['Zaken']
			)
			->willReturn('Je rapport "Zaken" leverde 3 rijen.');

		$this->assertSame(expected: 'Je rapport "Zaken" leverde 3 rijen.', actual: (new ScheduledReportMailText(l10n: $l10n))->delivered(rowCount: 3, reportName: 'Zaken'));
	}//end testTheDeliveredLineWithATranslatorUsesItsPlural()
}//end class
