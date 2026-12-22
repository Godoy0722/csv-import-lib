<?php

/**
 * @file plugins/importexport/csv/shared/tests/Unit/Handlers/CsvColumnStandardizerTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CsvColumnStandardizerTest
 *
 * @brief Reordering, adding and dropping columns, and the CSVs that are refused
 */

namespace APP\plugins\importexport\csv\shared\tests\Unit\Handlers;

use APP\plugins\importexport\csv\shared\exceptions\CsvColumnsException;
use APP\plugins\importexport\csv\shared\handlers\CsvColumnStandardizer;
use APP\plugins\importexport\csv\shared\tests\BaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CsvColumnStandardizer::class)]
class CsvColumnStandardizerTest extends BaseTestCase
{
    private string $input;
    private string $output;

    protected function setUp(): void
    {
        parent::setUp();
        $this->input = tempnam(sys_get_temp_dir(), 'csv_std_in_');
        $this->output = tempnam(sys_get_temp_dir(), 'csv_std_out_');
        unlink($this->output);
    }

    protected function tearDown(): void
    {
        @unlink($this->input);
        @unlink($this->output);
        parent::tearDown();
    }

    public function testReordersAddsAndDropsColumnsByName(): void
    {
        file_put_contents($this->input, "\xEF\xBB\xBFc,extra,a,unused\n3,x,1,\n\n6,,4,\n");

        $result = $this->standardizer()->standardize($this->input, $this->output);

        $this->assertTrue($result['changed']);
        $this->assertSame(['extra', 'unused'], $result['removed']);
        $this->assertSame(['b'], $result['added']);
        $this->assertSame(['extra'], $result['removedWithData']);
        $this->assertSame("a,b,c\n1,,3\n4,,6\n", file_get_contents($this->output));
    }

    public function testMatchingColumnsStillWriteAnIdenticalCopy(): void
    {
        file_put_contents($this->input, "a,b,c\n1,2,3\n");

        $result = $this->standardizer()->standardize($this->input, $this->output);

        $this->assertFalse($result['changed']);
        $this->assertSame("a,b,c\n1,2,3\n", file_get_contents($this->output));
        $this->assertSame("a,b,c\n1,2,3\n", file_get_contents($this->input));
    }

    public function testReportsWhetherKeptColumnsWereReordered(): void
    {
        $standardizer = new CsvColumnStandardizer(['a', 'b', 'c'], ['a']);

        file_put_contents($this->input, "x,a,c\n0,1,3\n");
        $this->assertFalse($standardizer->standardize($this->input, $this->output)['reordered']);

        file_put_contents($this->input, "c,a,b\n3,1,2\n");
        $this->assertTrue($standardizer->standardize($this->input, $this->output)['reordered']);
    }

    public function testRefusesDuplicateColumns(): void
    {
        file_put_contents($this->input, "a,c,a\n1,2,3\n");

        $this->expectException(CsvColumnsException::class);
        $this->standardizer()->standardize($this->input, $this->output);
    }

    public function testMissingRequiredColumnsAreAddedEmptyAndReported(): void
    {
        file_put_contents($this->input, "b,c\n1,2\n");

        $result = $this->standardizer()->standardize($this->input, $this->output);

        $this->assertSame(['a'], $result['missingRequired']);
        $this->assertSame("a,b,c\n,1,2\n", file_get_contents($this->output));
    }

    public function testRefusesRowsThatDontLineUpWithTheHeader(): void
    {
        file_put_contents($this->input, "a,b,c\n1,2\n");

        try {
            $this->standardizer()->standardize($this->input, $this->output);
            $this->fail('Expected a CsvColumnsException');
        } catch (CsvColumnsException) {
            $this->assertFileDoesNotExist($this->output);
        }
    }

    private function standardizer(): CsvColumnStandardizer
    {
        return new CsvColumnStandardizer(['a', 'b', 'c'], ['a', 'c']);
    }
}
