<?php

/**
 * @file plugins/importexport/csv/shared/forms/CsvStandardizeForm.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CsvStandardizeForm
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Shared base form that uploads one CSV so its columns can be standardized. Each
 *        application (OJS/OPS/OMP) extends this and provides its own import type options.
 */

namespace APP\plugins\importexport\csv\shared\forms;

use PKP\components\forms\FieldSelect;
use PKP\components\forms\FieldUpload;
use PKP\components\forms\FormComponent;
use PKP\facades\Locale;

define('FORM_CSV_STANDARDIZE', 'csvStandardize');

class CsvStandardizeForm extends FormComponent
{
    public $id = FORM_CSV_STANDARDIZE;
    public $method = 'POST';

    /**
     * @param array $importTypes Array of ['value' => string, 'label' => string]
     */
    public function __construct(string $action, string $uploadUrl, array $importTypes, string $defaultType)
    {
        $this->action = $action;
        $primaryLocale = Locale::getPrimaryLocale();
        $this->locales = [['key' => $primaryLocale, 'label' => Locale::getMetadata($primaryLocale)?->getDisplayName() ?? $primaryLocale]];

        $this
            ->addPage(['id' => 'default', 'submitButton' => ['label' => __('plugins.importexport.csv.standardize.form.submitButton')]])
            ->addGroup(['id' => 'default', 'pageId' => 'default'])
            ->addField(new FieldUpload('csvFile', [
                'label' => __('plugins.importexport.csv.standardize.form.csvFile'),
                'description' => __('plugins.importexport.csv.standardize.form.csvFile.description'),
                'isRequired' => true,
                'groupId' => 'default',
                'options' => [
                    'url' => $uploadUrl,
                    'acceptedFiles' => '.csv',
                ],
            ]))
            ->addField(new FieldSelect('importType', [
                'label' => __('plugins.importexport.csv.form.importType'),
                'isRequired' => true,
                'groupId' => 'default',
                'options' => $importTypes,
                'value' => $defaultType,
            ]));
    }
}
