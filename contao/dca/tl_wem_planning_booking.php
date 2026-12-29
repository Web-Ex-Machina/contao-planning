<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;
use WEM\PlanningBundle\Booking\BookingStatus;

$GLOBALS['TL_DCA']['tl_wem_planning_booking'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'ptable' => 'tl_wem_planning',
        // Bookings are made through BookingService (front end); a bare DCA row would
        // skip the link, history and mails.
        'notCreatable' => true,
        'notCopyable' => true,
        'enableVersioning' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'pid' => 'index',
                'resource,start' => 'index',
                'status,start' => 'index',
                'tokenHash' => 'unique',
            ],
        ],
    ],
    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_PARENT,
            'fields' => ['start DESC'],
            'headerFields' => ['title'],
            'panelLayout' => 'filter;sort,search,limit',
        ],
        'label' => [
            'fields' => ['start', 'lastname', 'firstname', 'status'],
            'format' => '%s – %s %s <span class="label-info">[%s]</span>',
        ],
        'operations' => [
            'edit',
            'confirm' => [
                'href' => '',
                'icon' => 'ok.svg',
            ],
            'refuse' => [
                'href' => '',
                'icon' => 'error.svg',
            ],
            'cancel' => [
                'href' => '',
                'icon' => 'delete--disabled.svg',
            ],
            'delete',
            'show',
        ],
    ],
    'palettes' => [
        'default' => '{booking_legend},type,resource,start,forceSlot,end,status;{contact_legend},firstname,lastname,email,phone,message',
    ],
    'fields' => [
        'id' => [
            'sql' => 'int(10) unsigned NOT NULL auto_increment',
        ],
        'pid' => [
            'foreignKey' => 'tl_wem_planning.title',
            'relation' => ['type' => 'belongsTo', 'load' => 'lazy'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'tstamp' => [
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'type' => [
            'filter' => true,
            'inputType' => 'select',
            'foreignKey' => 'tl_wem_planning_type.title',
            'eval' => ['mandatory' => true, 'chosen' => true, 'tl_class' => 'w50'],
            'relation' => ['type' => 'hasOne', 'load' => 'lazy'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'resource' => [
            'filter' => true,
            'inputType' => 'select',
            'foreignKey' => 'tl_wem_planning_resource.name',
            'eval' => ['mandatory' => true, 'chosen' => true, 'tl_class' => 'w50'],
            'relation' => ['type' => 'hasOne', 'load' => 'lazy'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'start' => [
            'sorting' => true,
            'flag' => DataContainer::SORT_DAY_DESC,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'forceSlot' => [
            'inputType' => 'checkbox',
            'eval' => ['doNotSaveEmpty' => true, 'tl_class' => 'w50 m12'],
        ],
        'end' => [
            'inputType' => 'text',
            'eval' => ['rgxp' => 'datim', 'readonly' => true, 'tl_class' => 'w50'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'status' => [
            'filter' => true,
            'inputType' => 'select',
            'options' => BookingStatus::values(),
            'reference' => &$GLOBALS['TL_LANG']['tl_wem_planning_booking']['statuses'],
            'eval' => ['readonly' => true, 'disabled' => true, 'tl_class' => 'w50'],
            'sql' => "varchar(32) NOT NULL default 'pending'",
        ],
        'firstname' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => "varchar(255) NOT NULL default ''",
        ],
        'lastname' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => "varchar(255) NOT NULL default ''",
        ],
        'email' => [
            'search' => true,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'rgxp' => 'email', 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => "varchar(255) NOT NULL default ''",
        ],
        'phone' => [
            'inputType' => 'text',
            'eval' => ['rgxp' => 'phone', 'maxlength' => 64, 'tl_class' => 'w50'],
            'sql' => "varchar(64) NOT NULL default ''",
        ],
        'message' => [
            'inputType' => 'textarea',
            'eval' => ['tl_class' => 'clr'],
            'sql' => 'text NULL',
        ],
        'tokenHash' => [
            'sql' => 'char(64) NULL',
        ],
        'tokenNonce' => [
            'sql' => 'char(32) NULL',
        ],
        'createdAt' => [
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'reminderSentAt' => [
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'history' => [
            'sql' => 'blob NULL',
        ],
    ],
];
