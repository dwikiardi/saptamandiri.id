<?php

return [

    // Kata "Dasbor" diganti "Dashboard" — permintaan klien; vendor filament-panels
    // menaruh label ini di lang/id/pages/dashboard.php miliknya, jadi kita
    // override lewat lang/vendor/filament-panels/id/pages/dashboard.php.
    'title' => 'Dashboard',

    'actions' => [

        'filter' => [

            'label' => 'Filter',

            'modal' => [

                'heading' => 'Filter',

                'actions' => [

                    'apply' => [

                        'label' => 'Terapkan',

                    ],

                ],

            ],

        ],

    ],

];
