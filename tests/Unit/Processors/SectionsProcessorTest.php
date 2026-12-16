<?php

/**
 * @file plugins/importexport/csv/shared/tests/Unit/Processors/SectionsProcessorTest.php
 */

namespace APP\plugins\importexport\csv\shared\tests\Unit\Processors;

use APP\plugins\importexport\csv\shared\processors\SectionsProcessor;
use APP\plugins\importexport\csv\shared\tests\BaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SectionsProcessor::class)]
class SectionsProcessorTest extends BaseTestCase
{
    public function testAbbrevBaseFromSectionTitleUsesFirstThreeCharactersUppercased(): void
    {
        $this->assertSame('RES', SectionsProcessor::abbrevBaseFromSectionTitle('Research article'));
        $this->assertSame('AB', SectionsProcessor::abbrevBaseFromSectionTitle('Ab'));
    }

    public function testGenerateUniqueSectionAbbrevFromTitleWithoutCollision(): void
    {
        $this->assertSame(
            'COR',
            SectionsProcessor::generateUniqueSectionAbbrevFromTitle('Corrigendum', ['ART', 'RA'])
        );
    }

    public function testGenerateUniqueSectionAbbrevFromTitleWithCollisionSuffixes(): void
    {
        $this->assertSame(
            'RES_1',
            SectionsProcessor::generateUniqueSectionAbbrevFromTitle('Research article', ['RES'])
        );
        $this->assertSame(
            'RES_2',
            SectionsProcessor::generateUniqueSectionAbbrevFromTitle('Research article', ['RES', 'RES_1'])
        );
    }

    public function testAddSectionLocaleStoresTitleAndAbbrevInTheRowLocale(): void
    {
        $section = $this->createMockSection(['id' => 5, 'title' => 'Note e contributi', 'abbrev' => 'NOT', 'locale' => 'it']);
        $savedTitles = $this->expectSectionSaved();

        SectionsProcessor::addSectionLocale($section, (object) ['sectionTitle' => ' Notes and contributions ', 'sectionAbbrev' => 'not', 'locale' => 'en']);

        $this->assertSame(['it' => 'Note e contributi', 'en' => 'Notes and contributions'], $savedTitles[0]['title']);
        $this->assertSame(['it' => 'NOT', 'en' => 'NOT'], $savedTitles[0]['abbrev']);
        $this->assertSame('Notes and contributions', $section->getTitle('en'));
    }

    /**
     * A row carrying only the abbreviation names the section with it, as a new section would be.
     */
    public function testAddSectionLocaleUsesAbbrevAsTitleWhenRowHasNoTitle(): void
    {
        $section = $this->createMockSection(['id' => 5, 'title' => 'Note e contributi', 'abbrev' => 'NOT', 'locale' => 'it']);
        $savedTitles = $this->expectSectionSaved();

        SectionsProcessor::addSectionLocale($section, (object) ['sectionTitle' => '', 'sectionAbbrev' => 'NOT', 'locale' => 'en']);

        $this->assertSame('NOT', $savedTitles[0]['title']['en']);
    }

    /**
     * Records what the repository is asked to save, as plain arrays.
     */
    private function expectSectionSaved(): \ArrayObject
    {
        $saved = new \ArrayObject();
        $this->mockSectionRepository()
            ->shouldReceive('edit')
            ->once()
            ->andReturnUsing(function ($section) use ($saved) {
                $saved[] = ['title' => $section->getTitle(null), 'abbrev' => $section->getAbbrev(null)];
            });

        return $saved;
    }
}
