<?php

/**
 * @file plugins/importexport/csv/shared/exceptions/CsvColumnsException.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CsvColumnsException
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief A CSV whose columns can't be standardized. Raised before anything is written.
 */

namespace APP\plugins\importexport\csv\shared\exceptions;

use Exception;

class CsvColumnsException extends Exception
{
    public function __construct(public readonly string $title, string $explanation, public readonly string $hint = '')
    {
        parent::__construct($explanation);
    }
}
