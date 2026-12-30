<?php

/**
 * @file plugins/importexport/csv/shared/tests/Unit/Processors/PublicationProcessorVersionTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class PublicationProcessorVersionTest
 *
 * @brief Tests that a version row writes only the texts it provides, and only in its own locale
 */

namespace APP\plugins\importexport\csv\shared\tests\Unit\Processors;

use APP\plugins\importexport\csv\shared\processors\PublicationProcessor;
use APP\plugins\importexport\csv\shared\tests\BaseTestCase;
use APP\publication\Publication;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(PublicationProcessor::class)]
class PublicationProcessorVersionTest extends BaseTestCase
{
    private const LOCALIZED_FIELDS = ['title' => 'title', 'subtitle' => 'subtitle', 'abstract' => 'abstract', 'coverage' => 'coverage', 'copyrightHolder' => 'copyrightHolder'];
    private const ENGLISH_TEXTS = ['title' => 'Title', 'subtitle' => 'Subtitle', 'abstract' => '<p>Abstract</p>', 'coverage' => 'global', 'copyrightHolder' => 'PKP'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mockRequest();
    }

    /** Apply a version row to a new version that already holds the English texts of the version before it. */
    private function processVersionRow(array $row): Publication
    {
        $basePublication = new Publication();
        foreach (self::ENGLISH_TEXTS as $field => $text) {
            $basePublication->setData($field, $text, 'en');
        }

        $emptyRow = array_fill_keys([...self::LOCALIZED_FIELDS, 'doi', 'references'], '');
        return PublicationProcessor::processVersionedPublicationCommons(
            clone $basePublication,
            (object) array_merge($emptyRow, $row),
            $basePublication,
            '',
            self::LOCALIZED_FIELDS,
            []
        );
    }

    public function testEmptyFieldsOfANewLocaleAreNotFilledWithAnotherLanguage(): void
    {
        $publication = $this->processVersionRow(['locale' => 'pt_BR', 'title' => 'Título']);

        $this->assertSame(['en' => 'Title', 'pt_BR' => 'Título'], $publication->getData('title'));
        foreach (['subtitle', 'abstract', 'coverage', 'copyrightHolder'] as $field) {
            $this->assertSame(['en' => self::ENGLISH_TEXTS[$field]], $publication->getData($field), $field);
        }
    }

    public function testEmptyFieldsOfAnExistingLocaleKeepTheirTexts(): void
    {
        $publication = $this->processVersionRow(['locale' => 'en', 'title' => 'New title']);

        $this->assertSame(['en' => 'New title'], $publication->getData('title'));
        foreach (['subtitle', 'abstract', 'coverage', 'copyrightHolder'] as $field) {
            $this->assertSame(['en' => self::ENGLISH_TEXTS[$field]], $publication->getData($field), $field);
        }
    }
}
