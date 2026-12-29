<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_content']['palettes']['planning_booking'] = '{type_legend},type,headline;{wem_planning_legend},wem_planning,wem_planning_type;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},guests,cssID;{invisible_legend:hide},invisible,start,stop';

$GLOBALS['TL_DCA']['tl_content']['fields']['wem_planning'] = [
    'inputType' => 'select',
    'foreignKey' => 'tl_wem_planning.title',
    'eval' => ['mandatory' => true, 'includeBlankOption' => true, 'chosen' => true, 'submitOnChange' => true, 'tl_class' => 'w50'],
    'relation' => ['type' => 'hasOne', 'load' => 'lazy'],
    'sql' => 'int(10) unsigned NOT NULL default 0',
];

$GLOBALS['TL_DCA']['tl_content']['fields']['wem_planning_type'] = [
    'inputType' => 'select',
    'eval' => ['includeBlankOption' => true, 'chosen' => true, 'tl_class' => 'w50'],
    'sql' => 'int(10) unsigned NOT NULL default 0',
];

$GLOBALS['TL_DCA']['tl_content']['palettes']['planning_manage'] = '{type_legend},type,headline;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},guests,cssID;{invisible_legend:hide},invisible,start,stop';
