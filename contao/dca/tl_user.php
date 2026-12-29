<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use WEM\PlanningBundle\Security\BookingAccessPolicy;

PaletteManipulator::create()
    ->addLegend('wem_planning_legend', 'amg_legend', PaletteManipulator::POSITION_BEFORE)
    ->addField(['wem_planning_plannings', 'wem_planning_planningp', 'wem_planning_resources', 'wem_planning_bookingp'], 'wem_planning_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('extend', 'tl_user')
    ->applyToPalette('custom', 'tl_user')
;

$GLOBALS['TL_DCA']['tl_user']['fields']['wem_planning_plannings'] = [
    'inputType' => 'checkbox',
    'foreignKey' => 'tl_wem_planning.title',
    'eval' => ['multiple' => true],
    'sql' => 'blob NULL',
];

$GLOBALS['TL_DCA']['tl_user']['fields']['wem_planning_planningp'] = [
    'inputType' => 'checkbox',
    'options' => BookingAccessPolicy::PLANNING_ACTIONS,
    'reference' => &$GLOBALS['TL_LANG']['MSC']['wem_planning']['rights'],
    'eval' => ['multiple' => true],
    'sql' => 'blob NULL',
];

$GLOBALS['TL_DCA']['tl_user']['fields']['wem_planning_resources'] = [
    'inputType' => 'checkbox',
    'eval' => ['multiple' => true],
    'sql' => 'blob NULL',
];

$GLOBALS['TL_DCA']['tl_user']['fields']['wem_planning_bookingp'] = [
    'inputType' => 'checkbox',
    'options' => BookingAccessPolicy::BOOKING_ACTIONS,
    'reference' => &$GLOBALS['TL_LANG']['MSC']['wem_planning']['rights'],
    'eval' => ['multiple' => true],
    'sql' => 'blob NULL',
];
