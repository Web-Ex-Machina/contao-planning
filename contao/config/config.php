<?php

declare(strict_types=1);

$GLOBALS['BE_MOD']['wem_planning'] = [
    'wem_planning_plannings' => [
        'tables' => ['tl_wem_planning', 'tl_wem_planning_type', 'tl_wem_planning_booking'],
    ],
    'wem_planning_resources' => [
        'tables' => ['tl_wem_planning_resource', 'tl_wem_planning_hours'],
    ],
    'wem_planning_closures' => [
        'tables' => ['tl_wem_planning_closure'],
    ],
];
