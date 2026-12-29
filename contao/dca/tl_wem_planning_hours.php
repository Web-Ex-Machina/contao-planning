<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_wem_planning_hours'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'ptable' => 'tl_wem_planning_resource',
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'pid' => 'index',
            ],
        ],
    ],
    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_PARENT,
            'fields' => ['weekday', 'startTime'],
            'headerFields' => ['name', 'email'],
            'panelLayout' => 'filter',
        ],
        'operations' => [
            'edit',
            'copy',
            'delete',
            'show',
        ],
    ],
    'palettes' => [
        'default' => '{hours_legend},planning,weekday,startTime,endTime',
    ],
    'fields' => [
        'id' => [
            'sql' => 'int(10) unsigned NOT NULL auto_increment',
        ],
        'pid' => [
            'foreignKey' => 'tl_wem_planning_resource.name',
            'relation' => ['type' => 'belongsTo', 'load' => 'lazy'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'tstamp' => [
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'planning' => [
            'filter' => true,
            'inputType' => 'select',
            'eval' => ['tl_class' => 'w50'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'weekday' => [
            'filter' => true,
            'inputType' => 'select',
            'options' => [1, 2, 3, 4, 5, 6, 7],
            'reference' => &$GLOBALS['TL_LANG']['tl_wem_planning_hours']['weekdays'],
            'eval' => ['mandatory' => true, 'tl_class' => 'w50'],
            'sql' => 'tinyint(1) unsigned NOT NULL default 1',
        ],
        'startTime' => [
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 5, 'placeholder' => '09:00', 'tl_class' => 'w50'],
            'sql' => 'smallint(4) unsigned NOT NULL default 0',
        ],
        'endTime' => [
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 5, 'placeholder' => '18:00', 'tl_class' => 'w50'],
            'sql' => 'smallint(4) unsigned NOT NULL default 0',
        ],
    ],
];
